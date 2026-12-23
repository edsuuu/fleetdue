<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\InspectionKind;
use App\Exceptions\OperationRefusedException;
use App\Exceptions\VehicleUnavailableException;
use App\Models\Inspection;
use App\Models\Rental;
use App\Models\User;
use Closure;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\FilesystemException;

final readonly class InspectionService
{
    private const array ACCEPTED_TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    private const int JPEG_QUALITY = 82;

    public function __construct(private VehicleSchedule $schedule) {}

    /**
     * O PHP recusa o envio antes de a aplicação ver o arquivo: a tela avisa antes de alguém fotografar.
     */
    public function serverLimitProblem(): ?string
    {
        $photoBytes = config()->integer('fleetdue.max_photo_kb') * 1024;
        $upload = (string) ini_get('upload_max_filesize');
        $post = (string) ini_get('post_max_size');
        $postBytes = ini_parse_quantity($post);

        // post_max_size 0 é sem limite; o POST precisa de folga além do arquivo.
        if (ini_parse_quantity($upload) >= $photoBytes && ($postBytes === 0 || $postBytes > $photoBytes)) {
            return null;
        }

        return sprintf(
            'Este servidor aceita menos que os %d MB de uma foto (upload_max_filesize %s, post_max_size %s). '
            .'Suba o sistema com "php artisan fleetdue:servir". Em PHP-FPM, aumente os dois valores no php.ini.',
            intdiv($photoBytes, 1024 * 1024),
            $upload,
            $post,
        );
    }

    /**
     * Confere lendo só o cabeçalho: imagem gigante é recusada sem ocupar a memória da decodificação.
     *
     * @throws OperationRefusedException
     */
    public function check(UploadedFile $file): void
    {
        $path = (string) $file->getRealPath();

        if (! is_file($path)) {
            throw new OperationRefusedException('Uma foto expirou antes de ser gravada. Tire ou escolha de novo.');
        }

        $maxKilobytes = config()->integer('fleetdue.max_photo_kb');

        if ($file->getSize() > $maxKilobytes * 1024) {
            throw new OperationRefusedException(sprintf('A foto passa de %d MB.', intdiv($maxKilobytes, 1024)));
        }

        $size = @getimagesize($path);

        if ($size === false || ! in_array($size[2], self::ACCEPTED_TYPES, true)) {
            throw new OperationRefusedException('O arquivo não é uma foto JPEG, PNG ou WebP.');
        }

        $maxMegapixels = config()->integer('fleetdue.max_photo_megapixels');

        if ($maxMegapixels * 1_000_000 < $size[0] * $size[1]) {
            throw new OperationRefusedException(sprintf('A foto tem mais de %d megapixels. Reduza a resolução da câmera.', $maxMegapixels));
        }
    }

    /**
     * Regrava as fotos fora da transação, para não segurar o único escritor do SQLite com o trabalho
     * de imagem. Dentro dela só entram a mudança de estado, a vistoria e as linhas de foto. Se algo
     * falhar, os arquivos regravados são apagados.
     *
     * @param  array{odometer_km: int, fuel_eighths: int, checklist: array<string, bool>, notes: string|null}  $reading
     * @param  list<array{file: UploadedFile, caption: string|null}>  $photos
     * @param  Closure(): Rental  $transition  a mudança de estado da locação que a vistoria acompanha
     *
     * @throws OperationRefusedException
     * @throws VehicleUnavailableException
     * @throws FilesystemException
     */
    public function record(Rental $rental, InspectionKind $kind, array $reading, array $photos, User $user, Closure $transition): Rental
    {
        $this->ensurePhotoCount(count($photos));
        $this->ensureOdometer($rental, $reading['odometer_km']);

        $written = [];
        $saved = false;

        try {
            foreach ($photos as $photo) {
                $written[] = ['path' => $this->rewrite($photo['file']), 'caption' => $photo['caption']];
            }

            $rental = $this->schedule->write(function () use ($kind, $reading, $written, $user, $transition): Rental {
                $rental = $transition();

                Inspection::query()
                    ->create([...$reading, 'rental_id' => $rental->id, 'kind' => $kind, 'user_id' => $user->id])
                    ->photos()
                    ->createMany($written);

                return $rental;
            });

            $saved = true;
        } finally {
            if (! $saved) {
                Storage::disk('local')->delete(array_column($written, 'path'));
            }
        }

        Log::channel('operacao')->info('[INFO] vistoria gravada', [
            'rental_id' => $rental->id,
            'kind' => $kind->value,
            'photos' => count($written),
            'user_id' => $user->id,
        ]);

        return $rental;
    }

    /**
     * @throws OperationRefusedException
     */
    private function ensurePhotoCount(int $count): void
    {
        $minimum = config()->integer('fleetdue.min_inspection_photos');
        $maximum = config()->integer('fleetdue.max_photos');

        if ($count < $minimum || $count > $maximum) {
            throw new OperationRefusedException(sprintf('A vistoria precisa de %d a %d fotos.', $minimum, $maximum));
        }
    }

    /**
     * @throws OperationRefusedException
     */
    private function ensureOdometer(Rental $rental, int $kilometers): void
    {
        // Na devolução o piso é o km da retirada; na retirada, o do cadastro do carro.
        $pickup = Inspection::query()->where('rental_id', $rental->id)->where('kind', InspectionKind::Pickup)->first();
        $floor = $pickup->odometer_km ?? $rental->vehicle->odometer_km ?? 0;

        if ($kilometers < $floor) {
            throw new OperationRefusedException(sprintf('A quilometragem não pode ser menor que %d km, a última registrada.', $floor));
        }
    }

    /**
     * Grava uma cópia em JPEG, em pé, com o lado maior limitado e sem nenhum metadado.
     *
     * @return string caminho no disco privado
     *
     * @throws OperationRefusedException
     * @throws FilesystemException
     */
    private function rewrite(UploadedFile $file): string
    {
        $this->check($file);

        $source = @imagecreatefromstring((string) file_get_contents((string) $file->getRealPath()));

        if ($source === false) {
            throw new OperationRefusedException('Uma das fotos está corrompida e não pôde ser lida. Remova e tire de novo.');
        }

        $photo = $this->upright($this->shrink($source), (string) $file->getRealPath());

        ob_start();
        imagejpeg($photo, null, self::JPEG_QUALITY);
        $jpeg = (string) ob_get_clean();

        $path = 'inspections/'.Str::random(40).'.jpg';
        Storage::disk('local')->put($path, $jpeg);

        return $path;
    }

    /**
     * Também troca a transparência por branco, porque JPEG não tem transparência.
     */
    private function shrink(GdImage $source): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $longest = max($width, $height);
        $side = min($longest, config()->integer('fleetdue.photo_max_side'));
        $targetWidth = max(1, intdiv($width * $side, $longest));
        $targetHeight = max(1, intdiv($height * $side, $longest));

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        return $canvas;
    }

    /**
     * Aplica a orientação do EXIF, que some na regravação. Gira depois de reduzir, para gastar menos memória.
     * ponytail: só lê EXIF de JPEG, que é o que câmera de celular grava; PNG e WebP ficam como vieram.
     */
    private function upright(GdImage $photo, string $path): GdImage
    {
        $exif = @exif_read_data($path);
        $orientation = $exif['Orientation'] ?? 1;

        // Ângulo no sentido anti-horário e se ainda precisa espelhar, para cada valor de Orientation.
        [$angle, $mirrored] = match ($orientation) {
            2 => [0, true],
            3 => [180, false],
            4 => [180, true],
            5 => [270, true],
            6 => [270, false],
            7 => [90, true],
            8 => [90, false],
            default => [0, false],
        };

        if ($angle !== 0) {
            $photo = imagerotate($photo, $angle, 0) ?: $photo;
        }

        if ($mirrored) {
            imageflip($photo, IMG_FLIP_HORIZONTAL);
        }

        return $photo;
    }
}
