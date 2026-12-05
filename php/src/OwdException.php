<?php

namespace OnlineWebDirectory\Site;

/**
 * A refusal. getMessage() holds the service's own words, getStatus() the HTTP
 * status (0 when there was none).
 */
class OwdException extends \RuntimeException
{
    /** @var int */
    private $status;

    public function __construct(string $message, int $status = 0)
    {
        parent::__construct($message);
        $this->status = $status;
    }

    public function getStatus(): int
    {
        return $this->status;
    }
}
