<?php
declare(strict_types=1);

namespace Bbs;

/**
 * An error that is shown to the admin as-is: status code, message and optional
 * per-field messages (e.g. ['slug' => 'Bereits vergeben']).
 */
final class HttpError extends \RuntimeException
{
    /** @param array<string, string> $fields */
    public function __construct(public readonly int $status, string $message, public readonly array $fields = [])
    {
        parent::__construct($message);
    }

    /** @param array<string, string> $fields */
    public static function invalid(array $fields): self
    {
        return new self(422, 'Bitte die markierten Felder prüfen.', $fields);
    }

    public static function notFound(): self
    {
        return new self(404, 'Nicht gefunden.');
    }
}
