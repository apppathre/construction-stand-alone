<?php

namespace App\Services;

use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * GD helper: validates an uploaded image and saves a copy no larger than $maxDim px on its longest side.
 */
class ImageResizeService
{
    /**
     * @return array{ok:bool,message:string,file?:string}
     */
    public function saveResized(UploadedFile $upload, string $dir, string $prefix, int $maxDim = 320): array
    {
        if (! $upload->isValid() || $upload->hasMoved()) {
            return ['ok' => false, 'message' => 'No valid image uploaded.'];
        }
        $maxBytes = (new DocumentAttachService())->maxImageBytes();
        if ($upload->getSize() > $maxBytes) {
            $mb = max(1, (int) round($maxBytes / (1024 * 1024)));

            return ['ok' => false, 'message' => "Image must be {$mb} MB or smaller."];
        }
        $tmp  = $upload->getTempName();
        $info = @getimagesize($tmp);
        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) {
            return ['ok' => false, 'message' => 'Please upload a JPG, PNG, GIF or WEBP image.'];
        }
        if (! (new DocumentAttachService())->ensureDir($dir)) {
            return ['ok' => false, 'message' => 'Upload folder is not writable.'];
        }

        [$w, $h] = $info;
        $png     = in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true);
        $name    = $prefix . '_' . bin2hex(random_bytes(6)) . ($png ? '.png' : '.jpg');
        $dest    = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $name;

        if (! function_exists('imagecreatetruecolor')) {
            // GD missing: keep the original file untouched.
            $ext  = $png ? 'png' : 'jpg';
            $name = $prefix . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
            $upload->move($dir, $name, true);

            return ['ok' => true, 'message' => 'Saved (GD not available, not resized).', 'file' => $name];
        }

        $src = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($tmp),
            IMAGETYPE_PNG  => @imagecreatefrompng($tmp),
            IMAGETYPE_GIF  => @imagecreatefromgif($tmp),
            default        => @imagecreatefromwebp($tmp),
        };
        if (! $src) {
            return ['ok' => false, 'message' => 'Could not read the image.'];
        }

        $scale = min(1, $maxDim / max($w, $h));
        $nw    = max(1, (int) round($w * $scale));
        $nh    = max(1, (int) round($h * $scale));
        $dst   = imagecreatetruecolor($nw, $nh);
        if ($png) {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        } else {
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        $ok = $png ? imagepng($dst, $dest, 6) : imagejpeg($dst, $dest, 85);
        imagedestroy($src);
        imagedestroy($dst);

        return $ok
            ? ['ok' => true, 'message' => 'Image saved.', 'file' => $name]
            : ['ok' => false, 'message' => 'Could not write the resized image.'];
    }
}
