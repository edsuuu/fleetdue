<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Domain\InspectionKind;
use App\Exceptions\OperationRefusedException;
use App\Exceptions\VehicleUnavailableException;
use App\Models\Inspection;
use App\Models\Rental;
use App\Models\User;
use App\Services\InspectionService;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Features\SupportFileUploads\WithFileUploads;

/**
 * Vistoria no celular, igual na retirada e na devolução: leitura do painel, itens conferidos e uma
 * foto por requisição. As visões são livewire.inspections.fields e livewire.inspections.photos.
 */
trait FillsInspection
{
    use WithFileUploads {
        _uploadErrored as private livewireUploadErrored;
    }

    /**
     * Nomes dos arquivos temporários já conferidos, na ordem em que chegaram. Travada: o navegador
     * não escolhe caminho de arquivo.
     *
     * @var list<string>
     */
    #[Locked]
    public array $photos = [];

    /** @var array<string, string> legenda por foto */
    public array $captions = [];

    /** A foto que acabou de subir; vai para a lista e o campo volta a ficar vazio. */
    public mixed $photo = null;

    public string $odometer_km = '';

    public string $fuel_eighths = '';

    /** @var list<string> */
    public array $checklist = [];

    public string $notes = '';

    abstract private function refuse(string $field, string $message): void;

    /**
     * Campo corrigido perde o erro antigo. A foto fica de fora porque updatedPhoto() cuida do erro dela.
     */
    public function updated(string $property): void
    {
        if ($property !== 'photo') {
            $this->resetErrorBag($property);
        }
    }

    public function updatedPhoto(): void
    {
        $file = $this->photo;
        $this->reset('photo');
        $this->resetErrorBag(['photo', 'photos']);

        if (! $file instanceof TemporaryUploadedFile) {
            return;
        }

        $maximum = config()->integer('fleetdue.max_photos');

        try {
            if (count($this->photos) >= $maximum) {
                throw new OperationRefusedException(sprintf('A vistoria aceita no máximo %d fotos.', $maximum));
            }

            resolve(InspectionService::class)->check($file);
        } catch (OperationRefusedException $exception) {
            $file->delete();
            $this->refuse('photo', $exception->getMessage());

            return;
        }

        $this->photos[] = $file->getFilename();
    }

    public function removePhoto(string $filename): void
    {
        if (! in_array($filename, $this->photos, true)) {
            return;
        }

        $this->temporaryFile($filename)->delete();
        $this->photos = array_values(array_diff($this->photos, [$filename]));
        unset($this->captions[$this->captionKey($filename)]);
    }

    /**
     * Substitui o aviso genérico do Livewire: arquivo acima do limite do PHP, rede que caiu ou sessão vencida.
     *
     * @throws ValidationException
     */
    public function _uploadErrored(string $name, mixed $errorsInJson, bool $isMultiple): void
    {
        try {
            $this->livewireUploadErrored($name, $errorsInJson, $isMultiple);
        } catch (ValidationException) {
            Log::channel('operacao')->warning('[WARN] envio de foto falhou', ['rental_id' => $this->rentalId, 'user_id' => Auth::id()]);

            throw ValidationException::withMessages([
                'photo' => 'A foto não foi enviada. Confira a rede e o tamanho do arquivo e escolha de novo. O resto da vistoria continua aqui.',
            ]);
        }
    }

    /**
     * @param  Closure(): mixed  $check  o que recusa antes de gastar tempo com as fotos; a gravação confere tudo de novo
     * @param  Closure(): Rental  $transition  a mudança de estado da locação que a vistoria acompanha
     */
    private function recordInspection(InspectionService $inspections, Rental $rental, InspectionKind $kind, Closure $check, Closure $transition): bool
    {
        $files = $this->temporaryFiles();
        $photos = array_map(fn (TemporaryUploadedFile $file): array => [
            'file' => $file,
            'caption' => $this->caption($file->getFilename()),
        ], $files);
        $reading = [
            'odometer_km' => (int) $this->odometer_km,
            'fuel_eighths' => (int) $this->fuel_eighths,
            'checklist' => $this->checklistAnswers(),
            'notes' => mb_trim($this->notes) === '' ? null : mb_trim($this->notes),
        ];

        /** @var User $user */
        $user = Auth::user();

        try {
            $check();
            $inspections->record($rental, $kind, $reading, $photos, $user, $transition);
        } catch (VehicleUnavailableException|OperationRefusedException $exception) {
            $this->refuse('form', $exception->getMessage());

            return false;
        } catch (FilesystemException $exception) {
            Log::channel('operacao')->error('[ERRO] falha ao guardar as fotos da vistoria', ['rental_id' => $rental->id, 'exception' => $exception]);
            $this->addError('form', 'Não foi possível guardar as fotos. Nada foi salvo; tente de novo.');

            return false;
        }

        foreach ($files as $file) {
            $file->delete();
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $rules  o que a tela pede além da vistoria
     * @param  array<string, string>  $messages
     * @param  array<string, string>  $attributes
     *
     * @throws ValidationException
     */
    private function validateInspection(int $floor, string $floorMessage, array $rules, array $messages, array $attributes): void
    {
        $this->dropExpiredPhotos();
        $minimum = config()->integer('fleetdue.min_inspection_photos');

        $this->validate([
            ...$rules,
            'odometer_km' => ['bail', 'required', 'integer', 'min:'.$floor, 'max:9999999'],
            'fuel_eighths' => ['required', 'integer', 'between:0,8'],
            'checklist' => ['array'],
            'checklist.*' => ['in:'.implode(',', array_keys(Inspection::CHECKLIST))],
            'notes' => ['nullable', 'string', 'max:2000'],
            'photos' => ['array', 'min:'.$minimum],
            'captions.*' => ['nullable', 'string', 'max:120'],
        ], [
            ...$messages,
            'odometer_km.min' => $floorMessage,
            'photos.min' => sprintf('Envie ao menos %d fotos do carro.', $minimum),
        ], [
            ...$attributes,
            'odometer_km' => 'quilometragem',
            'fuel_eighths' => 'combustível',
            'notes' => 'observações',
            'captions.*' => 'legenda',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectionData(InspectionService $inspections): array
    {
        return [
            'limitProblem' => $inspections->serverLimitProblem(),
            'fuel' => $this->fuel_eighths === '' ? null : (int) $this->fuel_eighths,
            'items' => Inspection::CHECKLIST,
            'grid' => array_map(fn (TemporaryUploadedFile $file): array => [
                'name' => $file->getFilename(),
                'key' => $this->captionKey($file->getFilename()),
                'url' => $file->temporaryUrl(),
            ], $this->temporaryFiles()),
            'minimum' => config()->integer('fleetdue.min_inspection_photos'),
            'maximum' => config()->integer('fleetdue.max_photos'),
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function checklistAnswers(): array
    {
        $answers = [];

        foreach (array_keys(Inspection::CHECKLIST) as $item) {
            $answers[$item] = in_array($item, $this->checklist, true);
        }

        return $answers;
    }

    /**
     * O Livewire apaga envios com mais de um dia: ficha esquecida aberta não pode quebrar a tela.
     */
    private function dropExpiredPhotos(): void
    {
        $this->photos = array_map(fn (TemporaryUploadedFile $file): string => $file->getFilename(), $this->temporaryFiles());
    }

    /**
     * @return list<TemporaryUploadedFile>
     */
    private function temporaryFiles(): array
    {
        $files = array_map($this->temporaryFile(...), $this->photos);

        return array_values(array_filter($files, fn (TemporaryUploadedFile $file): bool => $file->exists() === true));
    }

    private function temporaryFile(string $filename): TemporaryUploadedFile
    {
        return new TemporaryUploadedFile($filename, FileUploadConfiguration::disk());
    }

    private function caption(string $filename): ?string
    {
        $caption = mb_trim($this->captions[$this->captionKey($filename)] ?? '');

        return $caption === '' ? null : $caption;
    }

    /** O ponto do nome do arquivo seria lido pelo wire:model como nível do array. */
    private function captionKey(string $filename): string
    {
        return pathinfo($filename, PATHINFO_FILENAME);
    }
}
