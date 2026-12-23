<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Foundation\Console\ServeCommand;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'locadora:servir')]
final class Serve extends ServeCommand
{
    protected $signature = 'locadora:servir
                    {--host= : Endereço em que o servidor atende; 0.0.0.0 abre para a rede local}
                    {--port= : Porta em que o servidor atende}
                    {--tries=10 : Quantas portas seguintes tentar quando a porta está ocupada}
                    {--no-reload : Não reinicia o servidor quando o .env muda}';

    protected $description = 'Sobe o servidor com os limites de envio que as fotos da vistoria precisam';

    /**
     * O serve do Laravel abre um processo filho e não repassa -d. Sem estes limites, o PHP padrão
     * recusa foto acima de 2 MB.
     *
     * @return list<string>
     */
    #[Override]
    protected function serverCommand(): array
    {
        $photoMegabytes = intdiv(config()->integer('locadora.max_photo_kb') + 1023, 1024);

        /** @var list<string> $command */
        $command = parent::serverCommand();

        array_splice($command, (int) array_search('-S', $command, true), 0, [
            '-d', sprintf('upload_max_filesize=%dM', $photoMegabytes + 2),
            '-d', sprintf('post_max_size=%dM', $photoMegabytes + 4),
            '-d', 'memory_limit=512M',
        ]);

        return $command;
    }
}
