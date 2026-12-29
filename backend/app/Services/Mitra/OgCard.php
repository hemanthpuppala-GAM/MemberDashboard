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
    private const VERSION = 7;

    public static function answerFor(string $kind, string $id): ?MitraAnswer
    {
        $answer = $kind === 's'
            ? MitraShare::where('token', $id)->first()?->answer
            : MitraAnswer::where('code', $id)->first();

        return $answer && $answer->found && $answer->status !== 'hidden' ? $answer : null;
    }

    /** The page a crawler reads; $url is the address that was shared. */
    /** $titleOnly: the app shows no description (Instagram, Facebook…), so the invitation rides in the title. */
    public static function html(?MitraAnswer $a, string $url, string $imageBase, bool $titleOnly = false): string
    {
        $site = 'Golden Age Wisdom';
        if ($a) {
            $p = Mitra::present($a);
            $title = self::clip((string) ($p['question'] ?? ''), 110);
            $desc = self::invite($a);
            if ($titleOnly) {
                $title .= ' · '.self::invite($a, true);
            }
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
            .'<meta property="og:image:alt" content="'.$e(($a?->clip_speaker === 'sreedhar' ? "Master Sreedhar's answer" : "Guruji Dr. HariKrishna's answer").' · Dhyana Mitra').'">'
            .'<meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="'.$e($image).'">'
            .'</head><body><a href="'.$e($url).'">'.$e($title).'</a></body></html>';
    }

    /** The short line under the picture, in the asker's language: "Watch Guruji explain · 2 min · Ask your own question". */
    private static function invite(MitraAnswer $a, bool $askOnly = false): string
    {
        $t = [
            'en' => ['Watch Guruji explain', '{n} min', 'Ask Dhyana Mitra anything'],
            'te' => ['గురూజీ వివరణ చూడండి', '{n} ని.', 'ధ్యాన మిత్రను ఏదైనా అడగండి'],
            'te_latn' => ['Guruji vivarana chudandi', '{n} ni.', 'Dhyana Mitra ni edaina adagandi'],
            'kn' => ['ಗುರೂಜಿಯವರ ವಿವರಣೆ ನೋಡಿ', '{n} ನಿ.', 'ಧ್ಯಾನ ಮಿತ್ರನನ್ನು ಏನಾದರೂ ಕೇಳಿ'],
            'ta' => ['குருஜியின் விளக்கத்தைப் பாருங்கள்', '{n} நிமி.', 'தியான மித்ராவிடம் எதையும் கேளுங்கள்'],
            'hi' => ['गुरुजी का समझाना देखें', '{n} मिनट', 'ध्यान मित्र से कुछ भी पूछें'],
        ];
        $key = $a->lang === 'te' && $a->script === 'latin' ? 'te_latn' : ($t[$a->lang] ?? null ? $a->lang : 'en');
        [$watch, $min, $ask] = $t[$key];
        if ($a->clip_speaker === 'sreedhar') {
            $name = config("mitra.sreedhar.{$key}") ?? config('mitra.sreedhar.en');
            $watch = ['te' => "{$name} వివరణ చూడండి", 'te_latn' => "{$name} vivarana chudandi", 'kn' => "{$name} ಅವರ ವಿವರಣೆ ನೋಡಿ", 'ta' => "{$name} விளக்கத்தைப் பாருங்கள்", 'hi' => "{$name} का समझाना देखें"][$key] ?? "Watch {$name} explain";
        }
        if ($askOnly) {
            return $ask;
        }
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
        return substr(md5(self::VERSION.'|'.$a->clip_video.'|'.$a->clip_start.'|'.$a->clip_end.($a->clip_speaker === 'sreedhar' ? '|sreedhar' : '')), 0, 10);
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
        $gold = imagecolorallocate($im, 0xD9, 0xB4, 0x5A);
        $cream = imagecolorallocate($im, 0xF6, 0xF1, 0xE6);
        $green = imagecolorallocate($im, 0x14, 0x24, 0x1C);

        // The whole card is Guruji's clip (its YouTube thumbnail; a photo of Guruji when that is a dark Zoom screen
        // or unreachable). Without an answer: the deep green with the logo.
        $thumb = $a && $a->clip_video ? self::thumbnail($a->clip_video) : null;
        if ($a && $a->clip_video && (! $thumb || self::isDark($thumb))) {
            $thumb && imagedestroy($thumb);
            // (Guruji's photo only on his own answers.)
            $thumb = $a->clip_speaker === 'sir' ? (@imagecreatefromjpeg(resource_path('mitra/og/guruji.jpg')) ?: null) : null;
        }
        if ($thumb) {
            // Cover-fit into 1200×630 (crop the middle).
            $sw = imagesx($thumb);
            $sh = imagesy($thumb);
            $scale = max(self::W / $sw, self::H / $sh);
            $cw = (int) round(self::W / $scale);
            $ch = (int) round(self::H / $scale);
            imagecopyresampled($im, $thumb, 0, 0, (int) (($sw - $cw) / 2), (int) (($sh - $ch) / 2), self::W, self::H, $cw, $ch);
            imagedestroy($thumb);
        } else {
            for ($y = 0; $y < self::H; $y++) {
                $t = $y / self::H;
                imageline($im, 0, $y, self::W, $y, imagecolorallocate($im, (int) (0x18 - 0x0B * $t), (int) (0x2C - 0x14 * $t), (int) (0x22 - 0x0F * $t)));
            }
            self::logo($im, intdiv(self::W, 2) - 140, 90, 280);
        }

        // Bottom: a dark fade so the name reads on any picture.
        for ($y = self::H - 250; $y < self::H; $y++) {
            $t = ($y - (self::H - 250)) / 250;
            imageline($im, 0, $y, self::W, $y, imagecolorallocatealpha($im, 8, 16, 12, (int) round(127 - 122 * min(1, $t * 1.3))));
        }

        // Non-profit, highlighted: a gold pill at the top left.
        $pill = 'A free, non-profit meditation service';
        $box = imagettfbbox(20, 0, $font, $pill);
        $pw = $box[2] - $box[0] + 44;
        imagefilledrectangle($im, 36, 32, 36 + $pw, 80, $gold);
        imagefilledellipse($im, 36, 56, 48, 48, $gold);
        imagefilledellipse($im, 36 + $pw, 56, 48, 48, $gold);
        imagettftext($im, 20, 0, 50, 64, $green, $font, $pill);

        // Bottom left: the logo, the name and the invitation. Bottom right: a gold ▶ with the clip's length — kept
        // in the corner so the title printed on Guruji's thumbnail stays readable.
        self::logo($im, 40, self::H - 128, 84);
        imagettftext($im, 46, 0, 140, self::H - 72, $cream, $serif, 'Dhyana Mitra');
        $ask = $a?->clip_speaker === 'sreedhar' ? 'Ask anything · Master Sreedhar answers in his own words' : 'Ask anything · Guruji answers in his own words';
        imagettftext($im, self::fit($font, 23, $ask, 760), 0, 143, self::H - 36, $gold, $font, $ask);
        if ($a && $a->clip_video) {
            $cx = self::W - 82;
            $cy = self::H - 82;
            imagefilledellipse($im, $cx, $cy, 96, 96, imagecolorallocatealpha($im, 0, 0, 0, 80));
            imagefilledellipse($im, $cx, $cy, 84, 84, $gold);
            imagefilledpolygon($im, [$cx - 12, $cy - 20, $cx + 23, $cy, $cx - 12, $cy + 20], $green);
            if ($a->clip_end > $a->clip_start) {
                $d = $a->clip_end - $a->clip_start;
                $label = sprintf('%d:%02d', intdiv($d, 60), $d % 60);
                $box = imagettfbbox(24, 0, $font, $label);
                $lw = $box[2] - $box[0];
                imagettftext($im, 24, 0, $cx - 62 - $lw, $cy + 10, $cream, $font, $label);
            }
        }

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

    /** The Golden Age coin, cut to a circle (the file has dark corners). */
    private static function logo(\GdImage $im, int $x, int $y, int $size): void
    {
        $logo = @imagecreatefrompng(resource_path('mitra/og/logo.png'));
        if (! $logo) {
            return;
        }
        $tmp = imagecreatetruecolor($size, $size);
        imagecopyresampled($tmp, $logo, 0, 0, 0, 0, $size, $size, imagesx($logo), imagesy($logo));
        imagedestroy($logo);
        $r = $size / 2;
        for ($i = 0; $i < $size; $i++) {
            for ($j = 0; $j < $size; $j++) {
                if (($i + 0.5 - $r) ** 2 + ($j + 0.5 - $r) ** 2 <= ($r - 0.5) ** 2) {
                    imagesetpixel($im, $x + $i, $y + $j, imagecolorat($tmp, $i, $j));
                }
            }
        }
        imagedestroy($tmp);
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
