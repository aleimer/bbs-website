<?php
declare(strict_types=1);

namespace Bbs;

/** Small helpers to read and validate JSON request fields. */
final class Input
{
    /** @param array<string, mixed> $data */
    public function __construct(private array $data, private array $errors = [])
    {
    }

    public function str(string $key, int $max = 1000, bool $required = false, string $label = 'Dieses Feld'): string
    {
        $v = $this->data[$key] ?? '';
        $v = is_scalar($v) ? trim((string) $v) : '';
        if (!mb_check_encoding($v, 'UTF-8')) {
            $this->errors[$key] = 'Ungültige Zeichen (Text bitte erneut eingeben).';
            return '';
        }
        $v = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v);
        if ($required && $v === '') {
            $this->errors[$key] = "$label ist ein Pflichtfeld.";
        } elseif (mb_strlen($v) > $max) {
            $this->errors[$key] = "Maximal $max Zeichen.";
        }
        return $v;
    }

    public function html(string $key, bool $allowH1 = false): string
    {
        $v = $this->data[$key] ?? '';
        return Html::clean(is_string($v) ? $v : '', $allowH1);
    }

    public function bool(string $key, bool $default = true): bool
    {
        $v = $this->data[$key] ?? $default;
        return filter_var($v, FILTER_VALIDATE_BOOLEAN);
    }

    public function date(string $key, bool $required = true): ?string
    {
        $v = $this->str($key, 10);
        if ($v === '') {
            if ($required) {
                $this->errors[$key] = 'Bitte ein Datum angeben.';
            }
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        if ($d === false || $d->format('Y-m-d') !== $v) {
            $this->errors[$key] = 'Ungültiges Datum.';
            return null;
        }
        return $v;
    }

    /** A URL path under /uploads/ (image field) or empty. */
    public function upload(string $key): string
    {
        $v = $this->str($key, 500);
        if ($v !== '' && (!str_starts_with($v, '/uploads/') || str_contains($v, '..'))) {
            $this->errors[$key] = 'Bitte eine Datei aus der Mediathek wählen.';
        }
        return $v;
    }

    /** Link target: /path, https://..., mailto:, tel: or empty. */
    public function link(string $key): string
    {
        $v = $this->str($key, 500);
        if ($v !== '' && Html::safeUrl($v) === '') {
            $this->errors[$key] = 'Bitte einen Link wie /kontakt/ oder https://… angeben.';
        }
        return $v;
    }

    /** URL slug: given or derived from $fallback; lowercase letters, digits and hyphens. */
    public function slug(string $key, string $fallback): string
    {
        $v = $this->str($key, 120);
        $slug = Text::slug($v !== '' ? $v : $fallback);
        if ($slug === '') {
            $this->errors[$key] = 'Bitte eine Adresse (nur a–z, 0–9, -) angeben.';
        }
        return $slug;
    }

    public function error(string $key, string $message): void
    {
        $this->errors[$key] = $message;
    }

    /** Throws 422 with all collected field errors. */
    public function check(): void
    {
        if ($this->errors !== []) {
            throw HttpError::invalid($this->errors);
        }
    }
}
