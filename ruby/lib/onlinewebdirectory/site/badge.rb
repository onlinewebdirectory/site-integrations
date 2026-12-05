module OnlineWebDirectory
  module Site
    # The directory badge: a small picture that links to this site's page in the
    # directory. Shown only where the owner puts it. Never shown automatically.
    module Badge
      LINK = %r{<a\b([^>]*)>(.*?)</a\s*>}im.freeze
      IMAGE = /<img\b([^>]*)>/im.freeze
      ATTRIBUTE = /([a-zA-Z][a-zA-Z0-9_:-]*)\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'>]+))/.freeze
      HTTPS = %r{\Ahttps://[^\s"'<>\\]+\z}.freeze
      ESCAPES = { "&" => "&amp;", "<" => "&lt;", ">" => "&gt;", '"' => "&quot;", "'" => "&#x27;" }.freeze
      NAMED = { "amp" => "&", "lt" => "<", "gt" => ">", "quot" => '"', "apos" => "'" }.freeze

      module_function

      # Cuts badge HTML down to exactly one <a href> holding one <img src alt width height>.
      # https only. Everything else is dropped. Returns "" when no safe badge is left.
      def html(source)
        source = source["badge"].is_a?(Hash) ? source["badge"]["html"] : nil if source.is_a?(Hash)
        return "" unless source.is_a?(String) && !source.empty?

        source.scan(LINK) do |link, inside|
          href = attributes(link)["href"].to_s
          image = inside[IMAGE, 1]
          next unless image && href.match?(HTTPS)

          found = attributes(image)
          src = found["src"].to_s
          next unless src.match?(HTTPS)

          out = %(<a href="#{escape(href)}"><img src="#{escape(src)}" alt="#{escape(found["alt"].to_s)}")
          %w[width height].each { |name| out += %( #{name}="#{found[name]}") if found[name].to_s.match?(/\A[0-9]{1,4}\z/) }
          return "#{out}></a>"
        end
        ""
      end

      def attributes(text)
        found = {}
        text.to_s.scan(ATTRIBUTE) do |name, double, single, bare|
          found[name.downcase] ||= unescape(double || single || bare || "").strip
        end
        found
      end

      def escape(text)
        text.to_s.gsub(/[&<>"']/) { |char| ESCAPES[char] }
      end

      def unescape(text)
        text.to_s.gsub(/&(?:#(\d{1,7})|#[xX]([0-9a-fA-F]{1,6})|([a-zA-Z]+));/) do
          if Regexp.last_match(1) then [Regexp.last_match(1).to_i].pack("U")
          elsif Regexp.last_match(2) then [Regexp.last_match(2).to_i(16)].pack("U")
          else NAMED.fetch(Regexp.last_match(3).downcase, Regexp.last_match(0))
          end
        rescue RangeError
          ""
        end
      end
    end
  end
end
