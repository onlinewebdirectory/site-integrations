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
        $this->path = $path !== '' ? $path : getcwd() . DIRECTORY_SEPARATOR . self::FILE_NAME;
    }

    public function read(): array
    {
        return self::readJson($this->path);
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
