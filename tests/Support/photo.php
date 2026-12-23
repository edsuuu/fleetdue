<?php

declare(strict_types=1);

use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;

/**
 * JPEG de teste como o de um celular: metade esquerda vermelha, metade direita azul, com EXIF
 * de orientação e de GPS. Gerado na hora, sem foto de ninguém.
 */
function testJpeg(int $width = 200, int $height = 100, int $orientation = 1): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefilledrectangle($image, 0, 0, intdiv($width, 2) - 1, $height - 1, (int) imagecolorallocate($image, 255, 0, 0));
    imagefilledrectangle($image, intdiv($width, 2), 0, $width - 1, $height - 1, (int) imagecolorallocate($image, 0, 0, 255));

    ob_start();
    imagejpeg($image, null, 90);
    $jpeg = (string) ob_get_clean();

    // TIFF little-endian: IFD0 (orientação e ponteiro do GPS), IFD do GPS e a latitude em três frações.
    $tiff = 'II'.pack('vV', 42, 8)
        .pack('v', 2).pack('vvVvv', 0x0112, 3, 1, $orientation, 0).pack('vvVV', 0x8825, 4, 1, 38).pack('V', 0)
        .pack('v', 2).pack('vvV', 0x0001, 2, 2)."S\0\0\0".pack('vvVV', 0x0002, 5, 3, 68).pack('V', 0)
        .pack('V6', 23, 1, 33, 1, 0, 1);
    $exif = "Exif\0\0".$tiff;

    return mb_substr($jpeg, 0, 2, '8bit')."\xFF\xE1".pack('n', mb_strlen($exif, '8bit') + 2).$exif.mb_substr($jpeg, 2, null, '8bit');
}

function testPhoto(int $width = 200, int $height = 100, int $orientation = 1): File
{
    return UploadedFile::fake()->createWithContent('foto.jpg', testJpeg($width, $height, $orientation));
}
