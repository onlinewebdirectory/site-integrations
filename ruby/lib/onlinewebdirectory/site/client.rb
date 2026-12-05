require "json"
require "net/http"
require "uri"

module OnlineWebDirectory
  module Site
    # A refusal. `message` holds the service's own words, `status` the HTTP status (0 when there was none).
    class Error < StandardError
      attr_reader :status

      def initialize(message, status = 0)
        super(message)
        @status = status
      end
    end

    # Talks to Online Web Directory. Nothing is sent until the owner connects the site.
    class Client
      DEFAULT_API = "https://onlinewebdirectory.net".freeze
      UNREACHABLE = "Online Web Directory could not be reached. Try again in a moment.".freeze
      NO_ANSWER = "Online Web Directory gave no answer. Try again in a moment.".freeze
      NOT_CONNECTED = "This site is not connected yet. Run connect, then verify.".freeze
      STATE_FOR = 600 # seconds the site's answer is kept

      attr_accessor :api, :timeout, :platform
      attr_reader :store

      def initialize(api: nil, key: nil, store: nil, timeout: 20, platform: "ruby")
        @api = (api || ENV["OWD_API"] || DEFAULT_API).sub(%r{/+\z}, "")
        @store = store || Store.new
        @timeout = timeout
        @platform = platform
        @given = key
        @key = nil
        @dead = nil
        @looked_at = 0.0
        @state = nil
        @state_at = 0.0
        @lock = Mutex.new
      end

      # The host as the directory names it: lower case, no scheme, no path, no www.
      def self.clean_host(raw)
        host = raw.to_s.strip.downcase
        host = host.split("://", 2)[1].to_s if host.include?("://")
        host = host.split(%r{[/?#]}, 2)[0].to_s
        host.sub(/\Awww\./, "")
      end

      # --- the key -------------------------------------------------------

      # The site key: OWD_SITE_KEY, else the local file. nil when there is none.
      def key
        return @key if @key
        return nil if Time.now.to_f - @looked_at < 30

        reload
      end

      # Looks for the key again now.
      def reload
        @looked_at = Time.now.to_f
        @key = [@given, ENV["OWD_SITE_KEY"], @store.get("key")].find { |found| found && !found.empty? && found != @dead }
      end

      # After a 401: the key is no longer valid, so it is dropped everywhere this gem keeps it.
      def forget_key
        @lock.synchronize do
          dead = @key
          @dead = dead || @dead
          @key = nil
          @state = nil
          begin
            @store.update("key" => nil) if dead && @store.get("key") == dead
          rescue SystemCallError
            nil
          end
        end
      end

      # --- one call ------------------------------------------------------

      # One call. Returns the decoded body or raises Error carrying the service's own words.
      def call(method, path, body = nil, keyed: true)
        headers = {
          "Accept" => "application/json",
          "Content-Type" => "application/json",
          "User-Agent" => "onlinewebdirectory-site-ruby/#{VERSION}"
        }
        if keyed
          found = key
          raise Error.new(NOT_CONNECTED, 0) unless found

          headers["Authorization"] = "Bearer #{found}"
        end
        begin
          uri = URI.parse("#{@api}/v1/#{path.sub(%r{\A/+}, "")}")
          http = Net::HTTP.new(uri.host, uri.port)
          http.use_ssl = uri.scheme == "https"
          http.open_timeout = @timeout
          http.read_timeout = @timeout
          request = (method.to_s.upcase == "POST" ? Net::HTTP::Post : Net::HTTP::Get).new(uri.request_uri, headers)
          request.body = JSON.generate(body) unless body.nil?
          response = http.request(request)
          status = response.code.to_i
          raw = response.body.to_s
        rescue StandardError
          raise Error.new(UNREACHABLE, 0)
        end
        answer = begin
          JSON.parse(raw)
        rescue JSON::ParserError
          nil
        end
        return answer if status >= 200 && status < 300 && answer.is_a?(Hash)

        forget_key if status == 401 && keyed
        words = answer.is_a?(Hash) ? answer["error"] : nil
        raise Error.new(words && !words.to_s.empty? ? words.to_s : NO_ANSWER, status)
      end

      # --- joining -------------------------------------------------------

      # Step one: asks for a proof to serve and a secret to keep.
      def connect(host)
        call("POST", "site/connect", { "host" => self.class.clean_host(host) }, keyed: false)
      end

      # Step two: the service reads the proof file once and hands back the key.
      def verify(host, proof, secret, platform: nil, version: VERSION)
        answer = call("POST", "site/verify",
                      { "host" => self.class.clean_host(host), "proof" => proof, "secret" => secret,
                        "platform" => platform || @platform, "version" => version }, keyed: false)
        raise Error.new(NO_ANSWER, 0) if answer["key"].to_s.empty?

        @dead = nil
        @key = answer["key"].to_s
        remember(answer["site"]) if answer["site"].is_a?(Hash)
        answer
      end

      # --- the site ------------------------------------------------------

      # What the service last said, without asking again. nil when nothing is known.
      def last_site
        @state
      end

      # The site as the service sees it, kept for ten minutes.
      def site(fresh: false)
        return @state if !fresh && @state && Time.now.to_f - @state_at < STATE_FOR

        remember(call("GET", "site"))
      end

      # Saves the free listing. Returns the site.
      def listing(email: nil, name: nil, about: nil, kind: nil, contact: nil)
        body = { "email" => email, "name" => name, "about" => about, "kind" => kind, "contact" => contact }.compact
        remember(call("POST", "site/listing", body))
      end

      # Hands over counts. Returns how many rows were counted.
      def send_visits(day, batch, rows)
        call("POST", "site/visits", { "day" => day, "batch" => batch, "rows" => rows })["counted"].to_i
      end

      def visits
        call("GET", "site/visits")
      end

      # Opens a payment. Returns the page to pay on.
      def order(kind, email)
        call("POST", "site/orders", { "kind" => kind, "email" => email })["url"].to_s
      end

      def report
        call("GET", "site/report")
      end

      def recheck
        answer = call("POST", "site/recheck")
        remember(answer["site"]) if answer["site"].is_a?(Hash)
        answer
      end

      # Asks the service to look for the badge on the home page.
      # Returns { "badge" => "found", "missing" or "wait", "site" => ... }.
      def badge_check
        answer = call("POST", "site/badge")
        remember(answer["site"]) if answer["site"].is_a?(Hash)
        answer
      end

      private

      def remember(state)
        @state_at = Time.now.to_f
        @state = state
      end
    end
  end
end
