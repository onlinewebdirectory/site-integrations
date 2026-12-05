module OnlineWebDirectory
  module Site
    # The text this gem can answer for: an llms.txt made from the pages the owner
    # names, and robots.txt lines that let the named AI bots in. Both are off
    # until the owner switches them on. Nothing is written to disk.
    module Files
      module_function

      # The lines that let each named bot in: `User-agent: X` / `Allow: /`.
      def robots_lines(bots)
        Array(bots).map { |bot| bot.to_s.gsub(/[^A-Za-z0-9._-]/, "") }.reject(&:empty?)
                   .map { |name| "User-agent: #{name}\nAllow: /" }.join("\n\n")
      end

      # The bots a fix report asks to let in (its `robots_allow` line), or [].
      def robots_bots(report)
        lines = report.is_a?(Hash) ? Array(report["lines"]) : []
        lines.each do |line|
          apply = line.is_a?(Hash) ? line["apply"] : nil
          return Array(apply["bots"]).map(&:to_s) if apply.is_a?(Hash) && apply["do"] == "robots_allow"
        end
        []
      end

      # An llms.txt (see https://llmstxt.org) from the site's name, one line about it and its public pages.
      # `pages` is a list of hashes with title, url and optionally about, or [title, url] pairs.
      def llms_text(name, about = "", pages = [])
        out = ["# #{plain(name).empty? ? "Site" : plain(name)}", ""]
        out.push("> #{plain(about)}", "") unless plain(about).empty?
        out.push("## Main pages", "")
        Array(pages).each do |page|
          if page.is_a?(Hash)
            page = page.transform_keys(&:to_s)
            out << line(page["title"], page["url"], page["about"])
          else
            out << line(*Array(page)[0, 3])
          end
        end
        "#{out.join("\n")}\n"
      end

      def plain(text)
        text.to_s.gsub(/<[^>]*>/, "").gsub(/\s+/, " ").strip
      end

      def line(title, url, about = "")
        title = plain(title).tr("[]", "  ").strip
        url = url.to_s.gsub(/[\s()<>]/, "")
        about = plain(about)
        about = "#{about[0, 157].rstrip}..." if about.length > 160
        "- [#{title.empty? ? url : title}](#{url})#{about.empty? ? "" : ": #{about}"}"
      end
    end
  end
end
