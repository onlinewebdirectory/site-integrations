<?php

namespace OnlineWebDirectory\Site;

/**
 * The small private file that holds the proof, the secret and the key.
 * It is made with mode 0600. Keep it out of version control.
 */
class Store
{
    const FILE_NAME = '.owd-site.json';

    /** @var string */
    public $path;

    public function __construct(?string $path = null)
    {
        $path = $path !== null && $path !== '' ? $path : Env::get('OWD_SITE_FILE');
        if ($path !== '') {
            $this->path = $path;
            return;
        }
        // No place was named. During a web request the working folder is usually
        // the folder the web server hands out, so nothing is read or kept there:
        // the key comes from OWD_SITE_KEY, or from a file the owner names.
        if (!in_array(PHP_SAPI, array('cli', 'phpdbg'), true)) {
            $this->path = '';
            return;
        }
        $this->path = getcwd() . DIRECTORY_SEPARATOR . self::FILE_NAME;
        $this->guarded = true;
    }

    /** @var bool True when the place was chosen for the owner, not by them. */
    private $guarded = false;

    /**
     * Whether a folder looks like one a web server hands out to anyone.
     */
    public static function publicFolder(string $dir): bool
    {
        $name = strtolower(basename($dir));
        if (in_array($name, array('public', 'public_html', 'htdocs', 'www', 'web', 'html', 'wwwroot', 'httpdocs', 'docroot'), true)) {
            return true;
        }
        foreach (array('index.php', 'index.html', 'index.htm') as $index) {
            if (is_file($dir . DIRECTORY_SEPARATOR . $index)) {
                return true;
            }
        }
        return false;
    }

    public function read(): array
    {
        return $this->path === '' ? array() : self::readJson($this->path);
    }

    public function get(string $name): ?string
    {
        $data = $this->read();
        return isset($data[$name]) && is_string($data[$name]) && $data[$name] !== '' ? $data[$name] : null;
    }

    /**
     * Sets the named values. A value of null removes the name.
     */
    public function update(array $changes): array
    {
        $data = $this->read();
        foreach ($changes as $name => $value) {
            if ($value === null) {
                unset($data[$name]);
            } else {
                $data[$name] = $value;
            }
        }
        $this->write($data);
        return $data;
    }

    public function write(array $data): void
    {
        if ($this->path === '') {
            throw new \RuntimeException('No private file is set. Set OWD_SITE_FILE to a path outside the folder your web server hands out.');
        }
        if ($this->guarded && self::publicFolder(dirname($this->path))) {
            throw new \RuntimeException('This folder looks like one your web server hands out, so the private file is not kept here. Run the command from a folder above it, or name a place with --file or OWD_SITE_FILE.');
        }
        ksort($data);
        self::writeJson($this->path, $data, true);
    }

    public static function readJson(string $path): array
    {
        $raw = is_file($path) ? @file_get_contents($path) : false;
        $data = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($data) ? $data : array();
    }

    /**
     * Writes a private file in one step, so a reader never sees half of it.
     */
    public static function writeJson(string $path, array $data, bool $pretty = false): void
    {
        $temp = dirname($path) . DIRECTORY_SEPARATOR . '.owd-site.' . bin2hex(random_bytes(6));
        $flags = JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | ($pretty ? JSON_PRETTY_PRINT : 0);
        $text = json_encode($data ?: new \stdClass(), $flags) . "\n";
        $old = umask(0077);
        $done = @file_put_contents($temp, $text, LOCK_EX);
        umask($old);
        if ($done === false) {
            throw new \RuntimeException('The private file could not be written: ' . $path);
        }
        @chmod($temp, 0600);
        if (!@rename($temp, $path)) {
            @unlink($temp);
            throw new \RuntimeException('The private file could not be written: ' . $path);
        }
    }
}
