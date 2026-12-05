# Online Web Directory for Ruby sites.
#
# See whether AI agents can get into your site, confirm your free directory
# listing, and count the AI agents that request your pages.
require_relative "site/version"
require_relative "site/store"
require_relative "site/client"
require_relative "site/visits"
require_relative "site/badge"
require_relative "site/files"
require_relative "site/handler"
require_relative "site/middleware"
require_relative "site/cli"

module OnlineWebDirectory
  module Site
    @default_lock = Mutex.new

    # The one Handler shared by the middleware and the view helpers in this process.
    def self.default
      @default_lock.synchronize { @default ||= Handler.new }
    end

    # The badge for a view, from what the service last said. "" when there is none.
    def self.badge_html
      default.badge_html
    end
  end
end
