require "optparse"

module OnlineWebDirectory
  module Site
    # The command line: connect, verify, status, listing, visits, buy, report, recheck, badge.
    module CLI
      PROOF_PATH = "/.well-known/owd-site.txt".freeze
      NAME = "owd-site".freeze
      BADGE_WORDS = {
        "found" => "We found the badge on your home page. The link from your directory page to your site is now a normal followed link.",
        "wait" => "We looked a moment ago. Try again in ten minutes.",
        "missing" => "We could not find the badge on your home page yet. If your site uses a page cache, clear it, then run this command again."
      }.freeze
      USAGE = <<~TEXT.freeze
        Online Web Directory for your site, version #{VERSION}.

        owd-site connect YOUR-DOMAIN     start connecting a site
        owd-site verify [--platform rails]
                                         finish connecting, once the proof is being served
        owd-site status                  pass or fail, score, date checked, what to do next, listing,
                                         what is paid, prices
        owd-site listing --email E --name N --about A --kind K [--contact C]
                                         confirm or change the free listing
        owd-site visits                  requests from AI agents
        owd-site buy monitor|report --email E
                                         open a payment page
        owd-site report                  the fix report, once bought
        owd-site recheck                 ask for a fresh look, with the monitor or the fix report
        owd-site badge                   ask the service to look for the badge on your home page

        --file PATH   where the private file is kept (default ./.owd-site.json, or OWD_SITE_FILE)
      TEXT

      module_function

      # A price in dollars, from the service's own cents.
      def money(cents)
        cents = cents.to_i
        (cents % 100).zero? ? "$#{cents / 100}" : format("$%.2f", cents / 100.0)
      end

      def day(stamp)
        stamp.to_s[0, 10].to_s
      end

      def score(value)
        value.nil? ? "not checked yet" : "#{value} out of 100"
      end

      # What to do next: the service's own words, in the order given, and how to act on each from here.
      def advice_lines(site)
        advice = site["advice"].is_a?(Array) ? site["advice"].select { |item| item.is_a?(Hash) } : []
        return [] if advice.empty?

        out = ["", "What to do next"]
        advice.each do |item|
          how = case item["action"]
                when "report", "monitor" then "#{NAME} buy #{item["action"]} --email <you@your-domain>"
                when "claim" then item["url"].to_s
                when "listing" then %(#{NAME} listing --email <you@your-domain> --name "<site name>" --about "<what it is>" --kind <kind>)
                when "badge" then "place the HTML from badge_html on your home page, then run: #{NAME} badge"
                else ""
                end
          out.push("", item["title"].to_s)
          out << "  #{item["body"]}" unless item["body"].to_s.empty?
          out << "  #{item["label"].to_s.empty? ? "" : "#{item["label"]}: "}#{how}" unless how.empty?
        end
        out << ""
      end

      # One plain line for what the badge check said.
      def badge_line(answer)
        found = answer.is_a?(Hash) ? answer["badge"] : nil
        BADGE_WORDS[%w[found wait].include?(found) ? found : "missing"]
      end

      # What the service said, in plain words. The free facts are pass or fail, the score and the date.
      # With advice, what to do next follows the free facts.
      def status_lines(site, advice: false)
        prices = site["prices"] || {}
        paid = site["paid"] || {}
        out = ["Site: #{site["host"]}"]
        out << if site["pass"].nil?
                 "Can AI agents get in: not checked yet. A new site is looked at within minutes."
               else
                 "Can AI agents get in: #{site["pass"] ? "pass" : "fail"}"
               end
        out << "Score: #{score(site["score"])}"
        out << "Checked: #{day(site["checked_at"]).empty? ? "not yet" : day(site["checked_at"])}"
        out.concat(advice_lines(site)) if advice
        listing = site["listing"]
        if listing
          words = %(Listing: #{listing["live"] ? "live" : "not live yet"}, "#{listing["name"]}" (#{listing["kind"]}))
          words += ", founding listing number #{listing["founding_number"]}" if listing["founding_number"]
          out << words
        else
          out << "Listing: not confirmed yet. It is free. Run: listing --email ... --name ... --about ... --kind ..."
        end
        out << if paid["monitor"]
                 "Monitor: running#{paid["monitor_until"] ? " until #{day(paid["monitor_until"])}" : ""}"
               else
                 "Monitor: not running. #{money(prices["monitor_cents"])} every #{prices["monitor_days"]} days. Run: buy monitor --email ..."
               end
        out << if paid["report"]
                 "Fix report: bought. Run: report"
               else
                 "Fix report: not bought. #{money(prices["report_cents"])} once. Run: buy report --email ..."
               end
        if paid["verified"]
          out << "Verified claim: yes"
        elsif prices["claim"]
          words = prices["claim_cents"].to_i.positive? ? "Verify #{site["host"]} for #{money(prices["claim_cents"])}" : "Verify this site"
          out << "Verified claim: no. #{words}: #{prices["claim"]}"
        end
        out << "Directory page: #{site["page"]}" if site["page"]
        out
      end

      def visits_lines(visits)
        out = ["Requests from AI agents, last 7 days: #{visits["week"].to_i}",
               "Requests from AI agents since #{visits["since"]}: #{visits["month"].to_i}"]
        unless visits["detail"]
          out << "Which agents came, which pages they asked for and the count for each day come with the monitor."
          return out
        end
        [["By agent", "agents", "agent"], ["By page", "pages", "path"], ["By day", "days", "day"]].each do |title, name, label|
          out.push("", "#{title}:")
          Array(visits[name]).each { |row| out << "  #{row["hits"].to_i}  #{row[label]}" }
        end
        out
      end

      def report_lines(report)
        first = report["score"].nil? ? "Your score is not known yet." : "Your score is #{report["score"]}."
        first += " With every ordinary point fixed it would be #{report["within_reach"]}." unless report["within_reach"].nil?
        out = [first, "Checked: #{day(report["checked_at"]).empty? ? "not yet" : day(report["checked_at"])}"]
        Array(report["lines"]).each do |line|
          out << ""
          out << "[#{line["ok"] ? "ok " : "fix"}] #{line["title"] || line["key"]}: #{line["points"].to_i} of #{line["max"].to_i}#{line["optional"] ? " (optional)" : ""}"
          [%w[Found found], %w[Why why], %w[Fix fix], %w[Sample sample]].each do |label, name|
            out << "  #{label}: #{line[name]}" unless line[name].to_s.empty?
          end
          apply = line["apply"] || {}
          if apply["do"] == "robots_allow"
            out << "  This gem can make the lines for your robots.txt:"
            Files.robots_lines(apply["bots"]).split("\n").each { |text| out << "    #{text}" }
          elsif apply["do"] == "llms_txt"
            out << "  This gem can answer /llms.txt for you. See llms.txt in the README."
          end
        end
        out
      end

      def run(argv, out: $stdout, err: $stderr)
        options = {}
        parser = OptionParser.new do |opts|
          opts.on("--file PATH") { |value| options[:file] = value }
          %i[email name about kind contact platform].each do |name|
            opts.on("--#{name} VALUE") { |value| options[name] = value }
          end
        end
        begin
          words = parser.parse(argv)
        rescue OptionParser::ParseError => e
          err.puts e.message
          return 2
        end
        command = words.shift
        store = Store.new(options[:file])
        client = Client.new(store: store, platform: options[:platform] || "ruby")

        case command
        when "connect"
          return usage(err) if words.empty?

          offer = client.connect(words[0])
          raise Error, Client::NO_ANSWER if offer["proof"].to_s.empty? || offer["secret"].to_s.empty?

          store.update("host" => offer["host"] || Client.clean_host(words[0]), "proof" => offer["proof"], "secret" => offer["secret"])
          out.puts "The proof and its secret are saved in #{store.path}. Keep that file private and out of version control."
          out.puts "If your site runs somewhere else, set this line in its environment and deploy:"
          out.puts ""
          out.puts "OWD_SITE_PROOF=#{offer["proof"]}"
          out.puts ""
          out.puts "The proof must open at https://#{offer["host"]}#{offer["path"] || PROOF_PATH}. It works for one hour (until #{offer["expires_at"]})."
          out.puts "Then run: verify"
        when "verify"
          saved = store.read
          raise Error, "There is no connection to finish. Run connect first." if [saved["host"], saved["proof"], saved["secret"]].any? { |value| value.to_s.empty? }

          answer = client.verify(saved["host"], saved["proof"], saved["secret"], platform: options[:platform])
          store.update("key" => answer["key"], "proof" => nil, "secret" => nil)
          out.puts "Connected. This is your site key. It is shown once. Set it in the environment where your site runs:"
          out.puts ""
          out.puts "OWD_SITE_KEY=#{answer["key"]}"
          out.puts ""
          out.puts "It is also saved in #{store.path}. You can now remove OWD_SITE_PROOF."
        when "status"
          out.puts status_lines(client.site(fresh: true), advice: true)
        when "listing"
          site = client.listing(email: options[:email], name: options[:name], about: options[:about], kind: options[:kind], contact: options[:contact])
          out.puts "Listing saved."
          out.puts status_lines(site)
        when "visits"
          out.puts visits_lines(client.visits)
        when "buy"
          return usage(err) unless %w[monitor report].include?(words[0]) && options[:email]

          url = client.order(words[0], options[:email])
          out.puts "Open this page to pay by card:"
          out.puts url
        when "report"
          out.puts report_lines(client.report)
        when "badge"
          out.puts badge_line(client.badge_check)
        when "recheck"
          answer = client.recheck
          out.puts "Score: #{score(answer["score"])}"
          out.puts "Checked: #{day(answer["checked_at"]).empty? ? "not yet" : day(answer["checked_at"])}"
        else
          return usage(err)
        end
        0
      rescue Error => e
        err.puts e.message
        1
      rescue SystemCallError => e
        err.puts "The private file could not be read or written: #{e.message}"
        1
      end

      def usage(err)
        err.puts USAGE
        2
      end
    end
  end
end
