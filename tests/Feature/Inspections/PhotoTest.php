<?php

declare(strict_types=1);

use App\Domain\InspectionKind;
use App\Domain\RentalStatus;
use App\Exceptions\OperationRefusedException;
use App\Models\Inspection;
use App\Models\InspectionPhoto;
use App\Models\Rental;
use App\Models\User;
use App\Services\InspectionService;
use App\Services\RentalService;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../../Support/photo.php';

beforeEach(function (): void {
    Storage::fake('local');
    $this->travelTo('2027-01-10 09:00:00');
    $this->user = User::factory()->create();
});

/**
 * @param  list<UploadedFile>  $files
 */
function recordPickup(Rental $rental, array $files, User $user): Rental
{
    return resolve(InspectionService::class)->record(
        $rental,
        InspectionKind::Pickup,
        ['odometer_km' => 10_500, 'fuel_eighths' => 6, 'checklist' => ['spare_tire' => true], 'notes' => null],
        array_map(fn (UploadedFile $file): array => ['file' => $file, 'caption' => null], $files),
        $user,
        fn (): Rental => resolve(RentalService::class)->pickUp($rental),
    );
}

function readyRental(): Rental
{
    return Rental::factory()->create(['starts_at' => '2027-01-10 10:00:00', 'ends_at' => '2027-01-12 10:00:00']);
}

/**
 * @return array{int, int, string} largura, altura e a cor do canto de cima à esquerda
 */
function storedPhoto(string $path): array
{
    $image = imagecreatefromstring((string) Storage::disk('local')->get($path));
    $color = imagecolorat($image, 2, 2);

    return [imagesx($image), imagesy($image), (($color >> 16) & 0xFF) > 128 ? 'vermelho' : 'azul'];
}

test('a foto guardada perde o EXIF e o GPS', function (): void {
    $original = testPhoto(orientation: 6);
    expect(exif_read_data($original->getRealPath()))->toHaveKeys(['Orientation', 'GPSLatitude']);

    recordPickup(readyRental(), [$original, testPhoto(), testPhoto(), testPhoto()], $this->user);

    foreach (InspectionPhoto::query()->get() as $photo) {
        expect($photo->path)->toStartWith('inspections/')->toEndWith('.jpg')
            ->and((string) Storage::disk('local')->get($photo->path))->not->toContain('Exif')
            ->and(exif_read_data(Storage::disk('local')->path($photo->path)))->not->toHaveKeys(['Orientation', 'GPSLatitude']);
    }
});

test('a foto fica em pé, seja qual for a posição do celular', function (int $orientation, array $expected): void {
    recordPickup(readyRental(), [testPhoto(orientation: $orientation), testPhoto(), testPhoto(), testPhoto()], $this->user);

    expect(storedPhoto(InspectionPhoto::query()->oldest('id')->firstOrFail()->path))->toBe($expected);
})->with([
    'normal' => [1, [200, 100, 'vermelho']],
    'espelhada' => [2, [200, 100, 'azul']],
    'de cabeça para baixo' => [3, [200, 100, 'azul']],
    'virada na vertical' => [4, [200, 100, 'vermelho']],
    'transposta' => [5, [100, 200, 'vermelho']],
    'deitada, girar à direita' => [6, [100, 200, 'vermelho']],
    'transversa' => [7, [100, 200, 'azul']],
    'deitada, girar à esquerda' => [8, [100, 200, 'azul']],
]);

test('o lado maior cai para 1600 px e foto menor não é ampliada', function (): void {
    recordPickup(readyRental(), [testPhoto(4000, 3000), testPhoto(3000, 4000), testPhoto(640, 480), testPhoto()], $this->user);

    $sizes = InspectionPhoto::query()->oldest('id')->get()->map(fn (InspectionPhoto $photo): array => array_slice(storedPhoto($photo->path), 0, 2));

    expect($sizes->take(3)->all())->toBe([[1600, 1200], [1200, 1600], [640, 480]]);
});

test('PNG e WebP entram e saem como JPEG', function (string $name): void {
    $file = UploadedFile::fake()->image($name, 320, 240);

    recordPickup(readyRental(), [$file, testPhoto(), testPhoto(), testPhoto()], $this->user);

    $path = InspectionPhoto::query()->oldest('id')->firstOrFail()->path;
    expect(getimagesize(Storage::disk('local')->path($path))[2])->toBe(IMAGETYPE_JPEG);
})->with(['foto.png', 'foto.webp']);

test('o que não é foto, ou passa dos limites, é recusado antes de decodificar', function (Closure $file, string $message): void {
    expect(fn () => resolve(InspectionService::class)->check($file()))->toThrow(OperationRefusedException::class, $message);
})->with([
    'texto com nome de foto' => [fn () => UploadedFile::fake()->createWithContent('foto.jpg', 'isto não é uma foto'), 'JPEG, PNG ou WebP'],
    'GIF' => [fn () => UploadedFile::fake()->image('foto.gif'), 'JPEG, PNG ou WebP'],
    'acima de 8 MB' => [fn () => UploadedFile::fake()->createWithContent('foto.jpg', testJpeg().str_repeat("\0", 8 * 1024 * 1024)), 'passa de 8 MB'],
    // Cabeçalho PNG de 20.000 x 20.000 sem pixel nenhum: só dá para recusar lendo o cabeçalho.
    '400 megapixels' => [fn () => UploadedFile::fake()->createWithContent('foto.png', "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NNC5', 20_000, 20_000, 8, 2, 0, 0, 0).pack('N', 0)), 'mais de 50 megapixels'],
]);

test('foto corrompida é recusada com mensagem, sem sobra na pasta', function (): void {
    $whole = UploadedFile::fake()->image('foto.png', 40, 40);
    $broken = UploadedFile::fake()->createWithContent('foto.png', mb_substr((string) file_get_contents($whole->getRealPath()), 0, 40, '8bit'));

    expect(fn (): Rental => recordPickup(readyRental(), [testPhoto(), testPhoto(), testPhoto(), $broken], $this->user))
        ->toThrow(OperationRefusedException::class, 'não pôde ser lida')
        ->and(Storage::disk('local')->allFiles('inspections'))->toBeEmpty()
        ->and(Inspection::query()->count())->toBe(0);
});

test('o GD termina antes de abrir a transação', function (): void {
    $rental = readyRental();
    $written = [];
    Event::listen(TransactionBeginning::class, function () use (&$written): void {
        $written[] = count(Storage::disk('local')->allFiles('inspections'));
    });

    recordPickup($rental, [testPhoto(), testPhoto(), testPhoto(), testPhoto()], $this->user);

    expect($written[0])->toBe(4);
});

test('se a transação falha no meio, os arquivos regravados são apagados', function (): void {
    $rental = readyRental();
    $saved = 0;
    InspectionPhoto::creating(function () use (&$saved): void {
        if (++$saved === 3) {
            throw new PDOException('disk I/O error');
        }
    });

    expect(fn (): Rental => recordPickup($rental, [testPhoto(), testPhoto(), testPhoto(), testPhoto()], $this->user))
        ->toThrow(OperationRefusedException::class, 'Nada foi salvo')
        ->and(Storage::disk('local')->allFiles('inspections'))->toBeEmpty()
        ->and(Inspection::query()->count())->toBe(0)
        ->and($rental->refresh()->status)->toBe(RentalStatus::Reserved);
});

test('visitante não abre a foto; quem entrou abre, sem cache compartilhado', function (): void {
    recordPickup(readyRental(), [testPhoto(), testPhoto(), testPhoto(), testPhoto()], $this->user);
    $photo = InspectionPhoto::query()->firstOrFail();

    $this->get(route('photos.show', $photo))->assertRedirect(route('login'));

    $response = $this->actingAs($this->user)->get(route('photos.show', $photo))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect($response->headers->get('Cache-Control'))->toContain('private');

    Storage::disk('local')->delete($photo->path);
    $this->get(route('photos.show', $photo))->assertNotFound();
    $this->get('/fotos/999999')->assertNotFound();
});

test('limite do PHP menor que o da aplicação é avisado com o comando certo', function (): void {
    config(['locadora.max_photo_kb' => 1]);
    expect(resolve(InspectionService::class)->serverLimitProblem())->toBeNull();

    config(['locadora.max_photo_kb' => 4 * 1024 * 1024]);
    expect(resolve(InspectionService::class)->serverLimitProblem())
        ->toContain('upload_max_filesize')
        ->toContain('php artisan locadora:servir');
});
