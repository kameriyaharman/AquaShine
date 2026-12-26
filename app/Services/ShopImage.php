<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * The shop's logo and photo. WhatsApp shows one of them above every message that carries our link:
 * it reads the og:image tag of the linked page, so the picture must be a small public JPEG.
 */
class ShopImage
{
    public const KINDS = ['logo', 'photo'];

    public static function save(string $kind, UploadedFile $file): void
    {
        $src = @imagecreatefromstring($file->getContent());
        if (! $src) {
            throw ValidationException::withMessages(['image' => 'Yeh photo khul nahi rahi. JPG ya PNG daaliye.']);
        }
        imagepalettetotruecolor($src);
        // 1200x630 is the shape WhatsApp shows large. A photo fills it, a logo sits whole on white.
        Storage::put("shop/$kind-wide.jpg", self::fit($src, 1200, 630, $kind === 'photo'));
        if ($kind === 'logo') {
            $k = min(1, 400 / max(imagesx($src), imagesy($src)));
            $small = imagecreatetruecolor($w = max(1, (int) round(imagesx($src) * $k)), $h = max(1, (int) round(imagesy($src) * $k)));
            imagealphablending($small, false); // keeps a see-through background see-through
            imagesavealpha($small, true);
            imagecopyresampled($small, $src, 0, 0, 0, 0, $w, $h, imagesx($src), imagesy($src));
            ob_start();
            imagepng($small);
            Storage::put('shop/logo.png', ob_get_clean());
        }
        Setting::put('image_'.$kind, substr(md5($file->getContent()), 0, 8)); // changes the address, so old copies are not reused
    }

    private static function fit($src, int $w, int $h, bool $fill): string
    {
        [$sw, $sh] = [imagesx($src), imagesy($src)];
        $k = $fill ? max($w / $sw, $h / $sh) : min($w * 0.8 / $sw, $h * 0.8 / $sh);
        [$dw, $dh] = [(int) round($sw * $k), (int) round($sh * $k)];
        $out = imagecreatetruecolor($w, $h);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $src, intdiv($w - $dw, 2), intdiv($h - $dh, 2), 0, 0, $dw, $dh, $sw, $sh);
        ob_start();
        imagejpeg($out, null, 82);

        return ob_get_clean();
    }

    public static function remove(string $kind): void
    {
        Storage::delete($kind === 'logo' ? ['shop/logo-wide.jpg', 'shop/logo.png'] : ['shop/photo-wide.jpg']);
        Setting::put('image_'.$kind, '');
    }

    public static function url(string $kind): ?string
    {
        $v = Setting::get('image_'.$kind);

        return $v === '' ? null : url('/shop/'.($kind === 'logo' ? 'logo.png' : 'photo.jpg')."?v=$v");
    }

    /** The picture for WhatsApp: the chosen one, or the other if only that is uploaded. */
    public static function preview(): ?string
    {
        $first = Setting::get('wa_image') === 'logo' ? 'logo' : 'photo';
        foreach ([$first, $first === 'logo' ? 'photo' : 'logo'] as $kind) {
            if (($v = Setting::get('image_'.$kind)) !== '') {
                return url("/shop/$kind-wide.jpg?v=$v");
            }
        }

        return null;
    }

    /** For PDFs, which can't fetch from the web. */
    public static function logoData(): ?string
    {
        return Setting::get('image_logo') !== '' && Storage::exists('shop/logo.png') ? 'data:image/png;base64,'.base64_encode(Storage::get('shop/logo.png')) : null;
    }

    public static function forClient(): array
    {
        return ['logo' => self::url('logo'), 'photo' => self::url('photo'), 'preview' => self::preview()];
    }
}
