require "securerandom"

module OnlineWebDirectory
  module Site
    # Counts requests from AI agents and crawlers. Only the agent's name, the
    # page path and the day are kept: no address, no visitor, nothing about people.
    # One per process.
    class Visits
      MAX_ROWS = 500
      PER_CALL = 200
      OTHER = "(other pages)".freeze
      PATH_LENGTH = 191

      attr_reader :agents, :agents_at, :counts, :pending, :every
      attr_accessor :last_flush

      def self.utc_day(now = Time.now)
        now.utc.strftime("%Y-%m-%d")
      end

      # The path only: no query string, so nothing a visitor typed is kept.
      def self.clean_path(raw)
        path = raw.to_s.dup.force_encoding("UTF-8").scrub("?").split(/[?#]/, 2)[0].to_s
        (path.start_with?("/") ? path : "/")[0, PATH_LENGTH]
      end

      def initialize(client, every: 3600)
        @client = client
        @every = every
        @agents = {}
        @agents_at = 0.0
        @counts = {}
        @pending = []
        @last_flush = Time.now.to_f
        @lock = Mutex.new
        @sending = Mutex.new
      end

      # Takes the `agents` map from the site: name to a lower-case word found in the user agent.
      def agents=(map)
        return unless map.is_a?(Hash)

        @agents = map.each_with_object({}) { |(name, word), out| out[name.to_s] = word.to_s.downcase unless word.to_s.empty? }
        @agents_at = Time.now.to_f
      end

      # The agent a user agent belongs to, or "" when it is not one we count.
      def agent(user_agent)
        return "" if user_agent.nil? || user_agent.empty? || @agents.empty?

        text = user_agent.to_s.downcase
        @agents.each { |name, word| return name if text.include?(word) }
        ""
      end

      # Counts this request if an AI agent made it. Never counts when no key is set.
      def count(user_agent, path, now = Time.now)
        return false unless @client.key

        name = agent(user_agent)
        return false if name.empty?

        day = self.class.utc_day(now)
        row = [day, name, self.class.clean_path(path)]
        @lock.synchronize do
          # Past the cap, new pages are counted together, so nobody can grow
          # the table by asking for made-up addresses.
          row = [day, name, OTHER] if !@counts.key?(row) && @counts.size >= MAX_ROWS
          @counts[row] = @counts.fetch(row, 0) + 1
        end
        true
      end

      # Whether it is time to hand the counts over: an hour has passed, or the table is full.
      def due?(now = Time.now.to_f)
        return false if @counts.empty? && @pending.empty?

        waited = now - @last_flush
        waited >= @every || (@counts.size >= MAX_ROWS && waited >= [600, @every].min)
      end

      # Hands the counts to the directory. A batch that did not arrive is sent
      # again under the same name, so it is never counted twice.
      def flush
        result = { sent: 0, dropped: 0, kept: 0 }
        return result unless @client.key && @sending.try_lock

        begin
          @last_flush = Time.now.to_f
          waiting = @lock.synchronize do
            cut if @pending.empty?
            @pending.dup
          end
          waiting.each do |batch|
            begin
              @client.send_visits(batch["day"], batch["batch"], batch["rows"])
              result[:sent] += 1
            rescue Error => e
              break unless e.status == 422 # anything else waits for the next hour

              result[:dropped] += 1 # the service refused the batch itself
            end
            @lock.synchronize { @pending.delete_if { |other| other.equal?(batch) } }
          end
          result[:kept] = @pending.size
          result
        ensure
          @sending.unlock
        end
      end

      private

      # Turns the counts into batches. Each batch gets a name once and keeps it until it is sent.
      def cut
        oldest = self.class.utc_day(Time.now - 2 * 86_400)
        days = {}
        @counts.each do |(day, agent, path), hits|
          (days[day] ||= []) << { "agent" => agent, "path" => path, "hits" => hits } if day >= oldest
        end
        @counts = {}
        days.keys.sort.each do |day|
          days[day].sort_by { |row| -row["hits"] }.each_slice(PER_CALL) do |rows|
            @pending << { "batch" => SecureRandom.uuid, "day" => day, "rows" => rows }
          end
        end
      end
    end
  end
end
