<?php

namespace App\Services\Security;

use App\Models\Media;
use App\Models\StampedFile;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Gives each student their own copy of a PDF, stamped on every page with their email, the date
 * and their reference code (security plan S3). A leaked copy points back to the account.
 *
 * The stamp is a one-page PDF written here and laid over each page with qpdf (installed in the
 * images). Text is Latin only: PDF text without a shaping engine would break Arabic names, and
 * the reference code is enough for the office to find the account (S5).
 */
class PdfStamper
{
    public function url(User $user, Media $media, int $minutes = 2, bool $download = false): string
    {
        $stamped = StampedFile::query()->where('user_id', $user->id)->where('media_id', $media->id)->first();
        if (! $stamped || ! Storage::disk($stamped->disk)->exists($stamped->path)) {
            $stamped = $this->make($user, $media);
        }

        $name = addslashes($media->original_name ?: 'document.pdf');

        return Storage::disk($stamped->disk)->temporaryUrl($stamped->path, now()->addMinutes($minutes), [
            'ResponseContentType' => 'application/pdf',
            'ResponseContentDisposition' => ($download ? 'attachment' : 'inline').'; filename="'.$name.'"',
            'ResponseCacheControl' => 'private, no-store',
        ]);
    }

    public function make(User $user, Media $media): StampedFile
    {
        $dir = storage_path('app/private/stamping/'.Str::uuid());
        File::ensureDirectoryExists($dir);

        try {
            $in = "{$dir}/in.pdf";
            $stamp = "{$dir}/stamp.pdf";
            $out = "{$dir}/out.pdf";

            $source = Storage::disk($media->disk)->readStream($media->path) ?: throw new RuntimeException('Cannot read '.$media->path);
            $target = fopen($in, 'wb');
            stream_copy_to_stream($source, $target);
            fclose($target);
            is_resource($source) && fclose($source);

            file_put_contents($stamp, $this->stampPdf($this->footer($user), $this->diagonal($user)));

            // Page 1 of the stamp over every page. Exit code 3 means "done, with warnings".
            $result = Process::timeout(120)->run(['qpdf', $in, '--overlay', $stamp, '--from=', '--repeat=1', '--', $out]);
            if (! in_array($result->exitCode(), [0, 3], true) || ! is_file($out)) {
                throw new RuntimeException('qpdf failed: '.trim($result->errorOutput()));
            }

            $path = 'stamped/'.$media->uuid.'/'.$user->id.'-'.Str::random(12).'.pdf';
            $disk = Storage::disk($media->disk);
            $stream = fopen($out, 'rb');
            $disk->writeStream($path, $stream);
            is_resource($stream) && fclose($stream);

            $old = StampedFile::query()->where('user_id', $user->id)->where('media_id', $media->id)->first();
            if ($old) {
                rescue(fn () => $disk->delete($old->path), report: false);
            }

            return StampedFile::query()->updateOrCreate(
                ['user_id' => $user->id, 'media_id' => $media->id],
                ['disk' => $media->disk, 'path' => $path, 'size' => filesize($out)],
            );
        } finally {
            File::deleteDirectory($dir);
        }
    }

    public function footer(User $user): string
    {
        return implode('  |  ', array_filter([
            setting('site.name'),
            $user->email,
            now()->setTimezone(config('taalim.default_timezone'))->format('Y-m-d H:i'),
            'Ref '.$user->refCode(),
            'Personal copy - do not share',
        ]));
    }

    public function diagonal(User $user): string
    {
        return $user->email.'  -  Ref '.$user->refCode();
    }

    /** A one-page A4 PDF with a small footer line and a faint diagonal line (Helvetica, no embedded font). */
    public function stampPdf(string $footer, string $diagonal): string
    {
        $text = fn (string $s) => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], Str::ascii($s));

        $content = "q /GS1 gs 0.35 0.35 0.35 rg BT /F1 7 Tf 1 0 0 1 28 14 Tm ({$text($footer)}) Tj ET Q\n"
            ."q /GS2 gs 0.5 0.5 0.5 rg BT /F1 22 Tf 0.8192 0.5736 -0.5736 0.8192 110 260 Tm ({$text($diagonal)}) Tj ET Q\n";

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> /ExtGState << /GS1 5 0 R /GS2 6 0 R >> >> /Contents 7 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            '<< /Type /ExtGState /ca 0.75 /CA 0.75 >>',
            '<< /Type /ExtGState /ca 0.12 /CA 0.12 >>',
            '<< /Length '.strlen($content)." >>\nstream\n{$content}endstream",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $body) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref
0 '.(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
