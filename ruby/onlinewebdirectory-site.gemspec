require_relative "lib/onlinewebdirectory/site/version"

Gem::Specification.new do |spec|
  spec.name = "onlinewebdirectory-site"
  spec.version = OnlineWebDirectory::Site::VERSION
  spec.authors = ["Online Web Directory"]
  spec.summary = "Connect a Ruby site to Online Web Directory."
  spec.description = "See whether AI agents can get into your site, confirm your free directory listing, and count the AI agents that request your pages. Rack middleware and a command line. No dependencies."
  spec.homepage = "https://onlinewebdirectory.net/"
  spec.license = "MIT"
  spec.metadata = {
    "homepage_uri" => "https://onlinewebdirectory.net/",
    "source_code_uri" => "https://github.com/onlinewebdirectory/site-integrations/tree/main/ruby",
    "documentation_uri" => "https://github.com/onlinewebdirectory/site-integrations/tree/main/ruby#readme"
  }
  spec.required_ruby_version = ">= 2.7"
  spec.files = Dir["lib/**/*.rb", "exe/*", "README.md", "LICENSE"]
  spec.bindir = "exe"
  spec.executables = ["owd-site"]
  spec.require_paths = ["lib"]
end
