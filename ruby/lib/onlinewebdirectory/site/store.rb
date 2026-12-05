require "json"
require "securerandom"

module OnlineWebDirectory
  module Site
    # The small private file that holds the proof, the secret and the key.
    # It is made with mode 0600. Keep it out of version control.
    class Store
      FILE_NAME = ".owd-site.json".freeze

      attr_reader :path

      def initialize(path = nil)
        @path = path || ENV["OWD_SITE_FILE"] || File.join(Dir.pwd, FILE_NAME)
      end

      def read
        data = JSON.parse(File.read(@path, encoding: "UTF-8"))
        data.is_a?(Hash) ? data : {}
      rescue SystemCallError, JSON::ParserError
        {}
      end

      def get(name)
        value = read[name.to_s]
        value.is_a?(String) && !value.empty? ? value : nil
      end

      # Sets the named values. A value of nil removes the name.
      def update(changes)
        data = read
        changes.each do |name, value|
          value.nil? ? data.delete(name.to_s) : data[name.to_s] = value
        end
        write(data)
        data
      end

      def write(data)
        temp = File.join(File.dirname(File.expand_path(@path)), ".owd-site.#{SecureRandom.hex(6)}")
        begin
          File.open(temp, File::WRONLY | File::CREAT | File::EXCL, 0o600) do |out|
            out.write(JSON.pretty_generate(data.sort.to_h))
            out.write("\n")
          end
          File.chmod(0o600, temp)
          File.rename(temp, @path)
        ensure
          File.unlink(temp) if File.exist?(temp)
        end
      end
    end
  end
end
