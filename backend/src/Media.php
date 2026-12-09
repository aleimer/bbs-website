<?php
declare(strict_types=1);

namespace Bbs;

use Psr\Http\Message\UploadedFileInterface;

/**
 * Files in public/uploads/. New uploads go to uploads/YYYY/.
 *
 * Images are re-encoded with GD: scaled down to MAX_PX, metadata (EXIF, GPS)
 * removed, phone photos rotated upright. Only the listed file types are
 * accepted, checked by extension AND by content.
 */
final class Media
{
    private const MAX_PX = 2400;
    private const MAX_BYTES = 50 * 1024 * 1024;

    /** extension => allowed detected MIME types */
    private const TYPES = [
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'webp' => ['image/webp'],
        'gif'  => ['image/gif'],
        'pdf'  => ['application/pdf'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream'],
        'doc'  => ['application/msword', 'application/CDFV2', 'application/x-ole-storage', 'application/octet-stream'],
        'xls'  => ['application/vnd.ms-excel', 'application/CDFV2', 'application/x-ole-storage', 'application/octet-stream'],
        'ppt'  => ['application/vnd.ms-powerpoint', 'application/CDFV2', 'application/x-ole-storage', 'application/octet-stream'],
        'zip'  => ['application/zip'],
        'txt'  => ['text/plain'],
        'csv'  => ['text/plain', 'text/csv'],
        'mp4'  => ['video/mp4'],
    ];
    private const IMAGES = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    public static function dir(): string
    {
        return Paths::public() . '/uploads';
    }

    /** @return list<array{url: string, name: string, folder: string, size: int, modified: int, image: bool}> */
    public static function list(): array
    {
        $root = self::dir();
        if (!is_dir($root)) {
            return [];
        }
        $files = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            /** @var \SplFileInfo $f */
            if (!$f->isFile() || str_starts_with($f->getFilename(), '.')) {
                continue;
            }
            $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root)));
            $ext = strtolower($f->getExtension());
            $files[] = [
                'url'      => '/uploads' . $rel,
                'name'     => $f->getFilename(),
                'folder'   => trim(dirname($rel), '/.'),
                'size'     => $f->getSize(),
                'modified' => $f->getMTime(),
                'image'    => in_array($ext, self::IMAGES, true),
            ];
        }
        usort($files, fn(array $a, array $b): int => $b['modified'] <=> $a['modified'] ?: strcmp($a['url'], $b['url']));
        return $files;
    }

    /** @return array{url: string, name: string, folder: string, size: int, modified: int, image: bool} */
    public static function upload(UploadedFileInterface $file): array
    {
        if ($file->getError() === UPLOAD_ERR_INI_SIZE || $file->getError() === UPLOAD_ERR_FORM_SIZE) {
            throw new HttpError(413, 'Die Datei ist zu groß für den Server (max. ' . ini_get('upload_max_filesize') . ').');
        }
        if ($file->getError() !== UPLOAD_ERR_OK) {
            throw new HttpError(400, 'Upload fehlgeschlagen (Fehler ' . $file->getError() . ').');
        }
        if ((int) $file->getSize() > self::MAX_BYTES) {
            throw new HttpError(413, 'Die Datei ist zu groß (max. 50 MB).');
        }

        $original = (string) $file->getClientFilename();
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        if (!isset(self::TYPES[$ext])) {
            throw new HttpError(415, 'Dateityp .' . $ext . ' ist nicht erlaubt. Erlaubt: ' . implode(', ', array_keys(self::TYPES)) . '.');
        }

        $tmp = tempnam(Paths::data(), 'upl');
        $file->moveTo($tmp);
        try {
            $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
            if (!in_array($mime, self::TYPES[$ext], true)) {
                throw new HttpError(415, "Der Inhalt der Datei passt nicht zur Endung .$ext ($mime).");
            }
            if (in_array($ext, self::IMAGES, true) && $ext !== 'gif') {
                self::processImage($tmp, $mime);
            }

            $folder = self::dir() . '/' . date('Y');
            if (!is_dir($folder) && !mkdir($folder, 0775, true) && !is_dir($folder)) {
                throw new \RuntimeException("Cannot create $folder");
            }
            $base = Text::slug(pathinfo($original, PATHINFO_FILENAME)) ?: 'datei';
            $ext = $ext === 'jpeg' ? 'jpg' : $ext;
            $target = "$folder/$base.$ext";
            for ($i = 2; file_exists($target); $i++) {
                $target = "$folder/$base-$i.$ext";
            }
            if (!rename($tmp, $target)) {
                throw new \RuntimeException('Cannot store upload');
            }
            chmod($target, 0644);
        } finally {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }

        $url = '/uploads/' . date('Y') . '/' . basename($target);
        foreach (self::list() as $item) {
            if ($item['url'] === $url) {
                return $item;
            }
        }
        throw new \RuntimeException('Upload not found after saving');
    }

    /** Deletes a file. Returns false if it does not exist. */
    public static function delete(string $url): bool
    {
        $path = self::resolve($url);
        return $path !== null && unlink($path);
    }

    /** Where a file is used: list of "Seite: Titel" etc. */
    public static function usage(string $url): array
    {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $url) . '%';
        $out = [];
        foreach (Db::all("SELECT title FROM pages WHERE body LIKE ? ESCAPE '\\' OR image LIKE ? ESCAPE '\\' OR teaser LIKE ? ESCAPE '\\'", [$like, $like, $like]) as $r) {
            $out[] = 'Seite: ' . $r['title'];
        }
        foreach (Db::all("SELECT title FROM news WHERE body LIKE ? ESCAPE '\\' OR image LIKE ? ESCAPE '\\' OR teaser LIKE ? ESCAPE '\\'", [$like, $like, $like]) as $r) {
            $out[] = 'Meldung: ' . $r['title'];
        }
        foreach (Db::all("SELECT title FROM projects WHERE body LIKE ? ESCAPE '\\' OR image LIKE ? ESCAPE '\\' OR teaser LIKE ? ESCAPE '\\'", [$like, $like, $like]) as $r) {
            $out[] = 'Referenz: ' . $r['title'];
        }
        foreach (Db::all("SELECT key FROM settings WHERE value LIKE ? ESCAPE '\\'", [$like]) as $r) {
            $out[] = 'Einstellung: ' . $r['key'];
        }
        return $out;
    }

    /** Maps /uploads/... to a real file inside the uploads folder, or null. */
    private static function resolve(string $url): ?string
    {
        if (!str_starts_with($url, '/uploads/') || str_contains($url, '..') || str_contains($url, "\0")) {
            return null;
        }
        $root = realpath(self::dir());
        $path = realpath(self::dir() . substr($url, strlen('/uploads')));
        if ($root === false || $path === false || !is_file($path)) {
            return null;
        }
        $root = rtrim(str_replace('\\', '/', $root), '/') . '/';
        return str_starts_with(str_replace('\\', '/', $path), $root) ? $path : null;
    }

    /** Re-encodes the image in place: upright, max. MAX_PX, no metadata. */
    private static function processImage(string $path, string $mime): void
    {
        $img = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png'  => @imagecreatefrompng($path),
            'image/webp' => @imagecreatefromwebp($path),
            default      => false,
        };
        if ($img === false) {
            throw new HttpError(415, 'Das Bild konnte nicht gelesen werden.');
        }

        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($path);
            $img = match ((int) ($exif['Orientation'] ?? 1)) {
                3 => imagerotate($img, 180, 0),
                6 => imagerotate($img, -90, 0),
                8 => imagerotate($img, 90, 0),
                default => $img,
            };
        }

        $w = imagesx($img);
        $h = imagesy($img);
        if (max($w, $h) > self::MAX_PX) {
            $scale = self::MAX_PX / max($w, $h);
            $img = imagescale($img, (int) round($w * $scale), (int) round($h * $scale), IMG_BICUBIC);
        }

        $ok = match ($mime) {
            'image/jpeg' => imagejpeg($img, $path, 82),
            'image/png'  => (imagesavealpha($img, true) && imagepng($img, $path, 9)),
            'image/webp' => imagewebp($img, $path, 82),
        };
        if (!$ok) {
            throw new \RuntimeException('Could not write image');
        }
    }
}
