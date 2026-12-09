<?php
declare(strict_types=1);

namespace Bbs;

/**
 * Contact form: validates a submission, stores it in `messages` and e-mails it
 * to the address from the settings (contact_email).
 *
 * The message is stored first, so nothing is lost if sending mail fails; the
 * admin shows such messages with a hint.
 *
 * Spam protection without third-party services:
 * - honeypot field "website" (hidden from people, filled by many bots),
 * - Origin header must match the host (blocks forms posted from other sites),
 * - at most 3 messages per IP in 10 minutes and 50 in total per day,
 * - at most 3 links per message.
 */
final class Contact
{
    public const THANKS = 'Vielen Dank! Ihre Nachricht wurde gesendet. Wir melden uns so bald wie möglich.';
    /** Messages older than this are deleted automatically (data minimisation, DSGVO). */
    public const KEEP_DAYS = 180;

    /** Result pages below the contact page, used when the form is sent without JavaScript. */
    public const RESULT_PAGES = [
        'gesendet' => ['Nachricht gesendet', self::THANKS],
        'fehler'   => ['Nachricht nicht gesendet', 'Ihre Nachricht konnte leider nicht gesendet werden. Bitte prüfen Sie Ihre Angaben (Name, E-Mail, Nachricht, Zustimmung) und versuchen Sie es noch einmal – oder schreiben Sie uns direkt eine E-Mail.'],
    ];

    /** @return array{ok: true, message: string} */
    public static function submit(array $data, string $ip, string $origin, string $host): array
    {
        if ($origin !== '' && strcasecmp((string) parse_url($origin, PHP_URL_HOST), self::hostOnly($host)) !== 0) {
            throw new HttpError(403, 'Ungültige Anfrage.');
        }
        // Bots that fill the hidden field get a normal answer, but nothing is stored or sent.
        if (is_string($data['website'] ?? null) && trim($data['website']) !== '') {
            return ['ok' => true, 'message' => self::THANKS];
        }

        $in = new Input($data);
        $name = self::oneLine($in->str('name', 200, true, 'Der Name'));
        $email = self::oneLine($in->str('email', 200, true, 'Die E-Mail-Adresse'));
        $phone = self::oneLine($in->str('phone', 60));
        $message = $in->str('message', 5000, true, 'Die Nachricht');
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $in->error('email', 'Bitte eine gültige E-Mail-Adresse angeben.');
        }
        if (!$in->bool('consent', false)) {
            $in->error('consent', 'Bitte stimmen Sie der Verarbeitung Ihrer Angaben zu.');
        }
        if (preg_match_all('~https?://|www\.~i', $message) > 3) {
            $in->error('message', 'Bitte höchstens 3 Links in der Nachricht.');
        }
        $in->check();

        $ipHash = hash_hmac('sha256', $ip, self::secret());
        $recent = (int) Db::one("SELECT COUNT(*) n FROM messages WHERE ip_hash = ? AND created_at > datetime('now', '-10 minutes')", [$ipHash])['n'];
        $today = (int) Db::one("SELECT COUNT(*) n FROM messages WHERE created_at > datetime('now', '-1 day')")['n'];
        if ($recent >= 3 || $today >= 50) {
            throw new HttpError(429, 'Es wurden gerade sehr viele Nachrichten gesendet. Bitte versuchen Sie es später noch einmal oder schreiben Sie uns eine E-Mail.');
        }

        Db::run('INSERT INTO messages (name, email, phone, message, ip_hash) VALUES (?, ?, ?, ?, ?)', [$name, $email, $phone, $message, $ipHash]);
        $id = (int) Db::pdo()->lastInsertId();
        if (self::mail($name, $email, $phone, $message)) {
            Db::run('UPDATE messages SET mail_sent = 1 WHERE id = ?', [$id]);
        }
        Db::run("DELETE FROM messages WHERE created_at < datetime('now', ?)", ['-' . self::KEEP_DAYS . ' days']);
        return ['ok' => true, 'message' => self::THANKS];
    }

    // ------------------------------------------------------------------ admin

    public static function list(): array
    {
        return array_map(static function (array $r): array {
            $r['id'] = (int) $r['id'];
            $r['mail_sent'] = (bool) $r['mail_sent'];
            return $r;
        }, Db::all('SELECT id, created_at, name, email, phone, message, mail_sent FROM messages ORDER BY id DESC'));
    }

    public static function delete(int $id): void
    {
        if (Db::run('DELETE FROM messages WHERE id = ?', [$id]) === 0) {
            throw HttpError::notFound();
        }
    }

    // ---------------------------------------------------------------- helpers

    private static function mail(string $name, string $email, string $phone, string $message): bool
    {
        $to = Settings::get('contact_email');
        if ($to === '') {
            return false;
        }
        $from = Settings::get('mail_from') ?: $to;
        $site = Settings::get('site_url', 'https://www.bbs-international.com');
        $body = "Name: $name\nE-Mail: $email\n" . ($phone !== '' ? "Telefon: $phone\n" : '')
            . "\n" . str_replace("\r\n", "\n", $message) . "\n\n-- \nGesendet über das Kontaktformular auf $site\n"
            . "Mit „Antworten“ schreiben Sie direkt an den Absender.\n";
        $headers = [
            'From'                      => $from,
            'Reply-To'                  => $email,
            'MIME-Version'              => '1.0',
            'Content-Type'              => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => '8bit',
        ];
        $subject = mb_encode_mimeheader('Kontaktanfrage: ' . $name, 'UTF-8', 'Q');
        // -f sets the envelope sender; IONOS needs an address of the own domain there.
        return @mail($to, $subject, $body, $headers, '-f' . $from);
    }

    /** No line breaks in values that end up in mail headers or one-line fields. */
    private static function oneLine(string $v): string
    {
        return trim((string) preg_replace('/[\r\n]+/', ' ', $v));
    }

    private static function hostOnly(string $host): string
    {
        return (string) preg_replace('/:\d+$/', '', $host);
    }

    /** Random key for hashing IPs, created on first use and kept in the settings. */
    private static function secret(): string
    {
        $s = Settings::get('secret');
        if ($s === '') {
            $s = bin2hex(random_bytes(32));
            Settings::set('secret', $s);
        }
        return $s;
    }
}
