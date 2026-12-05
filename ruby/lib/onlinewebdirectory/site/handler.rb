module OnlineWebDirectory
  module Site
    # One site: the client, the counter and the few files this gem answers for.
    # Framework-neutral. The Rack middleware is a thin wrapper around `handle`.
    #
    # Options, all optional:
    #   llms_text      the whole llms.txt, in the owner's own words
    #   llms_pages     a list of pages ({ title:, url:, about: }) to make an llms.txt from
    #   site_name      the heading of a made llms.txt
    #   site_about     one line under the heading
    #   skip           path beginnings that are never counted, such as ["/assets/"]
    #   every          seconds between hand-overs of the counts (default 3600)
    #   flush_on_exit  hand the counts over when the process stops (default true)
    class Handler
      PROOF_PATH = "/.well-known/owd-site.txt".freeze
      LLMS_PATH = "/llms.txt".freeze

      attr_reader :client, :store, :visits

      def initialize(client: nil, store: nil, llms_text: nil, llms_pages: nil, site_name: "", site_about: "",
                     skip: [], every: 3600, flush_on_exit: true)
        @store = store || (client ? client.store : Store.new)
        @client = client || Client.new(store: @store)
        @visits = Visits.new(@client, every: every)
        @own_llms = llms_text
        @llms_pages = llms_pages
        @site_name = site_name
        @site_about = site_about
        @skip = Array(skip)
        @flag = Mutex.new
        @working = false
        @tried = 0.0
        at_exit { goodbye } if flush_on_exit
      end

      # Reads the site now and takes the list of agents to count from it.
      def refresh
        state = @client.site(fresh: true)
        @visits.agents = state["agents"]
        state
      end

      # The badge for a view, from what the service last said. "" when there is none.
      # It never calls the service, so it cannot slow a page down.
      def badge_html
        Badge.html(@client.last_site || {})
      end

      # The proof to serve while connecting: OWD_SITE_PROOF, else the local file.
      def proof
        (ENV["OWD_SITE_PROOF"].to_s.empty? ? @store.get("proof") : ENV["OWD_SITE_PROOF"]).to_s.strip
      end

      # The llms.txt text, or "" when the owner has not switched it on.
      def llms
        return @own_llms.to_s unless @own_llms.to_s.strip.empty?
        return Files.llms_text(@site_name, @site_about, @llms_pages) if @llms_pages && !@llms_pages.empty?

        ""
      end

      def robots_lines(bots)
        Files.robots_lines(bots)
      end

      # Returns [status, headers, body] when this gem answers the request, else nil.
      # A request that is not answered here is counted if an AI agent made it.
      # Counting can never break the request: every failure is swallowed.
      def handle(method, path, user_agent)
        path = Visits.clean_path(path)
        if %w[GET HEAD].include?(method.to_s.upcase)
          if path == PROOF_PATH
            found = proof
            return found.empty? ? nil : text(found)
          end
          if path == LLMS_PATH
            found = llms
            return text(found) unless found.empty?
          end
        end
        @visits.count(user_agent, path) unless @skip.any? { |start| path.start_with?(start.to_s) }
        tick
        nil
      rescue StandardError
        nil
      end

      # Hands the counts over now.
      def flush
        @visits.flush
      end

      private

      def text(body)
        body = body.to_s.dup.force_encoding("UTF-8")
        [200, { "content-type" => "text/plain; charset=utf-8", "content-length" => body.bytesize.to_s,
                "cache-control" => "no-store", "x-robots-tag" => "noindex" }, body]
      end

      # From the request path: starts a background thread when the agent list is
      # missing or old, or when the counts are due. Never waits for it.
      def tick
        return unless @client.key

        now = Time.now.to_f
        stale = if @visits.agents_at.positive?
                  now - @visits.agents_at >= [@visits.every, 600].max
                else
                  now - @tried >= 60
                end
        due = @visits.due?(now)
        return unless stale || due

        @flag.synchronize do
          return if @working

          @working = true
        end
        @tried = now
        begin
          Thread.new { work(due) }
        rescue StandardError
          @working = false
        end
      end

      def work(due)
        begin
          refresh
        rescue StandardError
          nil
        end
        begin
          @visits.flush if due
        rescue StandardError
          nil
        end
      ensure
        @working = false
      end

      def goodbye
        return if @visits.counts.empty? && @visits.pending.empty?

        @client.timeout = [@client.timeout, 5].min
        @visits.flush
      rescue StandardError
        nil
      end
    end
  end
end
