<?php

namespace App\Services\Mitra;

use App\Models\Mitra\MitraAnswer;
use App\Models\Mitra\MitraShare;
use Illuminate\Support\Facades\Http;

/**
 * The link preview WhatsApp, Facebook, Telegram… draw for a shared Dhyana Mitra answer (/mitra/s/{token},
 * /mitra/a/{code}). Their crawlers don't run the app, so the site's og.php asks for {@see html()}: the question as the
 * title, the start of the answer as the description, and a 1200×630 picture from {@see image()}: Guruji's clip (its
 * YouTube thumbnail) with a gold ▶, the logo and "Dhyana Mitra · Golden Age Wisdom". The picture holds only English
 * words (server fonts can't join Telugu or Kannada letters); the question and answer, in the asker's language, are in
 * the title and description, which the apps draw themselves. A crawler's visit is not counted as an open.
 */
class OgCard
{
    private const W = 1200;

    private const H = 630;

    /** Bump to redraw every cached picture. */
    private const VERSION = 5;

    public static function answerFor(string $kind, string $id): ?MitraAnswer
    {
        $answer = $kind === 's'
            ? MitraShare::where('token', $id)->first()?->answer
            : MitraAnswer::where('code', $id)->first();

        return $answer && $answer->found && $answer->status !== 'hidden' ? $answer : null;
    }

    /** The page a crawler reads; $url is the address that was shared. */
    public static function html(?MitraAnswer $a, string $url, string $imageBase): string
    {
        $site = 'Golden Age Wisdom';
        if ($a) {
            $p = Mitra::present($a);
            $title = self::clip((string) ($p['question'] ?? ''), 110);
            $desc = self::invite($a);
            $image = rtrim($imageBase, '/').'/'.$a->code.'.jpg?v='.self::version($a);
        } else {
            $title = 'Dhyana Mitra · Ask Guruji Dr. HariKrishna';
            $desc = "Answers from Guruji Dr. HariKrishna's own talks, with the video clip. Free daily meditation.";
            $image = rtrim($imageBase, '/').'/default.jpg?v='.self::VERSION;
        }
        $e = fn (string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return '<!doctype html><html lang="'.$e($a->lang ?? 'en').'"><head><meta charset="utf-8">'
            .'<title>'.$e($title).' · Dhyana Mitra</title>'
            .'<meta name="description" content="'.$e($desc).'">'
            .'<meta property="og:site_name" content="'.$e($site).' · Dhyana Mitra">'
            .'<meta property="og:type" content="article">'
            .'<meta property="og:url" content="'.$e($url).'">'
            .'<meta property="og:title" content="'.$e($title).'">'
            .'<meta property="og:description" content="'.$e($desc).'">'
            .'<meta property="og:image" content="'.$e($image).'">'
            .'<meta property="og:image:width" content="'.self::W.'"><meta property="og:image:height" content="'.self::H.'">'
            .'<meta property="og:image:alt" content="'.$e("Guruji Dr. HariKrishna's answer · Dhyana Mitra").'">'
            .'<meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="'.$e($image).'">'
            .'</head><body><a href="'.$e($url).'">'.$e($title).'</a></body></html>';
    }

    /** The short line under the picture, in the asker's language: "Watch Guruji explain · 2 min · Ask your own question". */
    private static function invite(MitraAnswer $a): string
    {
        $t = [
            'en' => ['Watch Guruji explain', '{n} min', 'Ask your own question'],
            'te' => ['గురూజీ వివరణ చూడండి', '{n} ని.', 'మీ ప్రశ్న అడగండి'],
            'te_latn' => ['Guruji vivarana chudandi', '{n} ni.', 'Mee prashna adagandi'],
            'kn' => ['ಗುರೂಜಿಯವರ ವಿವರಣೆ ನೋಡಿ', '{n} ನಿ.', 'ನಿಮ್ಮ ಪ್ರಶ್ನೆ ಕೇಳಿ'],
            'ta' => ['குருஜியின் விளக்கத்தைப் பாருங்கள்', '{n} நிமி.', 'உங்கள் கேள்வியைக் கேளுங்கள்'],
            'hi' => ['गुरुजी का समझाना देखें', '{n} मिनट', 'अपना सवाल पूछें'],
        ];
        $key = $a->lang === 'te' && $a->script === 'latin' ? 'te_latn' : ($t[$a->lang] ?? null ? $a->lang : 'en');
        [$watch, $min, $ask] = $t[$key];
        $parts = [$watch];
        if ($a->clip_end > $a->clip_start) {
            $parts[] = str_replace('{n}', (string) max(1, (int) round(($a->clip_end - $a->clip_start) / 60)), $min);
        }
        $parts[] = $ask;

        return '▶ '.implode(' · ', $parts);
    }

    private static function clip(string $s, int $n): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', $s) ?? $s);

        return mb_strlen($s) > $n ? rtrim(mb_substr($s, 0, $n - 1)).'…' : $s;
    }

    private static function version(MitraAnswer $a): string
    {
        return substr(md5(self::VERSION.'|'.$a->clip_video.'|'.$a->clip_start.'|'.$a->clip_end), 0, 10);
    }

    /** Path of the PNG for this answer (null: the generic card). Drawn once, then served from disk. */
    public static function image(?MitraAnswer $a): ?string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }
        $dir = storage_path('app/mitra/og');
        @mkdir($dir, 0775, true);
        $path = $dir.'/'.($a ? $a->code.'-'.self::version($a) : 'default-'.self::VERSION).'.jpg';
        if (is_file($path)) {
            return $path;
        }
        $img = self::draw($a);
        imagejpeg($img, $path.'.tmp', 84); // JPEG: WhatsApp skips preview pictures over ~300 KB
        imagedestroy($img);
        rename($path.'.tmp', $path);

        return $path;
    }

    private static function draw(?MitraAnswer $a): \GdImage
    {
        $font = resource_path('mitra/og/Manrope.ttf');
        $serif = resource_path('mitra/og/CormorantGaramond.ttf');
        $im = imagecreatetruecolor(self::W, self::H);
        imagealphablending($im, true);
        // Deep green, a little lighter at the top.
        for ($y = 0; $y < self::H; $y++) {
            $t = $y / self::H;
            $c = imagecolorallocate($im, (int) (0x18 - 0x0B * $t), (int) (0x2C - 0x14 * $t), (int) (0x22 - 0x0F * $t));
            imageline($im, 0, $y, self::W, $y, $c);
        }
        $gold = imagecolorallocate($im, 0xD9, 0xB4, 0x5A);
        $goldSoft = imagecolorallocate($im, 0xC9, 0xA2, 0x4A);
        $cream = imagecolorallocate($im, 0xF6, 0xF1, 0xE6);
        $mist = imagecolorallocate($im, 0xC9, 0xD6, 0xCC);
        $green = imagecolorallocate($im, 0x14, 0x24, 0x1C);

        // Guruji's clip: the YouTube thumbnail, 16:9, with a gold frame and a ▶.
        $thumb = $a && $a->clip_video ? self::thumbnail($a->clip_video) : null;
        // Live-stream thumbnails are often a black Zoom screen: then a photo of Guruji, with the same ▶.
        if ($a && $a->clip_video && (! $thumb || self::isDark($thumb))) {
            $thumb && imagedestroy($thumb);
            $thumb = @imagecreatefromjpeg(resource_path('mitra/og/guruji.jpg')) ?: null;
        }
        [$tx, $ty, $tw, $th] = [56, 96, 640, 360];
        if ($thumb) {
            imagefilledrectangle($im, $tx - 6, $ty - 6, $tx + $tw + 5, $ty + $th + 5, $goldSoft);
            $sw = imagesx($thumb);
            $sh = imagesy($thumb);
            // Crop to 16:9 (hqdefault has black bars top and bottom).
            $cropH = (int) round($sw * 9 / 16);
            imagecopyresampled($im, $thumb, $tx, $ty, 0, (int) max(0, ($sh - $cropH) / 2), $tw, $th, $sw, min($sh, $cropH));
            imagedestroy($thumb);
            $cx = $tx + intdiv($tw, 2);
            $cy = $ty + intdiv($th, 2);
            $shade = imagecolorallocatealpha($im, 0, 0, 0, 80);
            imagefilledellipse($im, $cx, $cy, 132, 132, $shade);
            imagefilledellipse($im, $cx, $cy, 116, 116, $gold);
            imagefilledpolygon($im, [$cx - 16, $cy - 26, $cx + 30, $cy, $cx - 16, $cy + 26], $green);
            if ($a->clip_end > $a->clip_start) {
                $d = $a->clip_end - $a->clip_start;
                $label = sprintf('%d:%02d', intdiv($d, 60), $d % 60);
                $bg = imagecolorallocatealpha($im, 0, 0, 0, 30);
                imagefilledrectangle($im, $tx + $tw - 108, $ty + $th - 52, $tx + $tw - 14, $ty + $th - 14, $bg);
                imagettftext($im, 22, 0, $tx + $tw - 96, $ty + $th - 23, $cream, $font, $label);
            }
        } else {
            // No clip (or YouTube unreachable): the logo, large, in place of the picture.
            self::logo($im, $tx + intdiv($tw, 2) - 150, $ty + intdiv($th, 2) - 150, 300);
        }

        // Right column: few words, room to breathe.
        $x = 748;
        self::logo($im, $x, 120, 84);
        imagettftext($im, 42, 0, $x + 100, 162, $cream, $serif, 'Dhyana Mitra');
        imagettftext($im, 14, 0, $x + 102, 192, $gold, $font, 'G O L D E N   A G E   W I S D O M');
        $size = self::fit($serif, 40, 'Guruji Dr. HariKrishna', self::W - $x - 48);
        imagettftext($im, $size, 0, $x, 300, $cream, $serif, 'Guruji Dr. HariKrishna');
        imagettftext($im, (int) round($size * 0.8), 0, $x, 300 + (int) round($size * 1.25), $mist, $serif, 'in his own words');
        imagesetthickness($im, 3);
        imageline($im, $x, 386, $x + 72, 386, $gold);
        imagesetthickness($im, 1);
        imagettftext($im, 24, 0, $x, 438, $gold, $font, 'Ask your own question');

        // Footer band.
        $band = imagecolorallocatealpha($im, 0xD9, 0xB4, 0x5A, 110);
        imagefilledrectangle($im, 0, self::H - 64, self::W, self::H, $band);
        imagettftext($im, 21, 0, 56, self::H - 23, $cream, $font, 'A free, non-profit meditation service  ·  daily meditation, together across the world');

        return $im;
    }

    /** The largest size (≤ $max) at which $text fits in $width pixels. */
    private static function fit(string $font, int $max, string $text, int $width): int
    {
        for ($size = $max; $size > 14; $size--) {
            $box = imagettfbbox($size, 0, $font, $text);
            if ($box && ($box[2] - $box[0]) <= $width) {
                return $size;
            }
        }

        return 14;
    }

    /** Mostly black or nearly so (average brightness of a sample grid below ~18%). */
    private static function isDark(\GdImage $img): bool
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $sum = 0;
        $n = 0;
        for ($i = 1; $i < 20; $i++) {
            for ($j = 1; $j < 12; $j++) {
                $rgb = imagecolorat($img, (int) ($w * $i / 20), (int) ($h * $j / 12));
                $sum += (($rgb >> 16) & 0xFF) * 0.299 + (($rgb >> 8) & 0xFF) * 0.587 + ($rgb & 0xFF) * 0.114;
                $n++;
            }
        }

        return $sum / $n < 45;
    }

    private static function logo(\GdImage $im, int $x, int $y, int $size): void
    {
        $logo = @imagecreatefrompng(resource_path('mitra/og/logo.png'));
        if ($logo) {
            imagecopyresampled($im, $logo, $x, $y, 0, 0, $size, $size, imagesx($logo), imagesy($logo));
            imagedestroy($logo);
        }
    }

    private static function thumbnail(string $video): ?\GdImage
    {
        foreach (['maxresdefault', 'hqdefault'] as $name) {
            try {
                $res = Http::timeout(8)->get("https://i.ytimg.com/vi/{$video}/{$name}.jpg");
                if ($res->successful() && strlen($res->body()) > 2000) {
                    $img = @imagecreatefromstring($res->body());
                    if ($img) {
                        return $img;
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return null;
    }
}
