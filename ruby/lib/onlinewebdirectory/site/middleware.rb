module OnlineWebDirectory
  module Site
    # Rack middleware. Serves the proof file while the site connects, counts
    # requests from AI agents, and optionally answers /llms.txt.
    #
    #   use OnlineWebDirectory::Site::Middleware
    class Middleware
      attr_reader :site

      def initialize(app, site: nil, **options)
        @app = app
        @site = site || (options.empty? ? Site.default : Handler.new(**options))
      end

      def call(env)
        answer = begin
          @site.handle(env["REQUEST_METHOD"], "#{env["SCRIPT_NAME"]}#{env["PATH_INFO"]}", env["HTTP_USER_AGENT"])
        rescue StandardError
          nil
        end
        return @app.call(env) unless answer

        status, headers, body = answer
        [status, headers, [env["REQUEST_METHOD"].to_s.upcase == "HEAD" ? "" : body]]
      end
    end
  end
end
