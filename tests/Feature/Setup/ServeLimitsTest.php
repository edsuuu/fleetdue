<?php

declare(strict_types=1);

use App\Console\Commands\Serve;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Symfony\Component\Console\Input\ArrayInput;

/**
 * @return list<string>
 */
function serveCommandLine(): array
{
    $command = resolve(Serve::class);
    $command->setLaravel(app());

    $input = new ArrayInput(['--host' => '127.0.0.1', '--port' => '4202'], $command->getDefinition());
    new ReflectionProperty($command, 'input')->setValue($command, $input);

    return new ReflectionMethod($command, 'serverCommand')->invoke($command);
}

function freePort(): int
{
    foreach (range(4202, 4209) as $port) {
        $socket = @stream_socket_server('tcp://127.0.0.1:'.$port);

        if ($socket !== false) {
            fclose($socket);

            return $port;
        }
    }

    throw new RuntimeException('Nenhuma porta livre entre 4202 e 4209.');
}

test('o comando leva os limites que a foto precisa', function (): void {
    $line = implode(' ', serveCommandLine());

    expect($line)
        ->toContain('-d upload_max_filesize=10M -d post_max_size=12M -d memory_limit=512M -S 127.0.0.1:4202');
});

test('os limites acompanham o tamanho máximo de foto configurado', function (): void {
    config(['locadora.max_photo_kb' => 10_241]);

    expect(implode(' ', serveCommandLine()))->toContain('upload_max_filesize=13M')->toContain('post_max_size=15M');
});

/**
 * APP_ENV=local porque o Laravel não liga o tratamento de sinais em ambiente de teste, e sem ele
 * o SIGTERM encerra o comando e deixa o servidor órfão.
 */
test('o servidor de verdade aceita um envio de 9 MB', function (): void {
    $port = freePort();
    $server = Process::path(base_path())->env(['APP_ENV' => 'local'])->timeout(60)->start([
        PHP_BINARY, 'artisan', 'locadora:servir', '--host=127.0.0.1', '--port='.$port, '--tries=0', '--no-reload',
    ]);

    try {
        $status = null;

        for ($attempt = 0; $attempt < 100 && $status !== 200; $attempt++) {
            Sleep::usleep(100_000);

            try {
                $status = Http::get(sprintf('http://127.0.0.1:%d/up', $port))->status();
            } catch (ConnectionException) {
                $status = null;
            }
        }

        expect($status)->toBe(200, $server->errorOutput());

        $photo = tmpfile();
        ftruncate($photo, 9 * 1024 * 1024);
        $response = Http::attach('photo', $photo, 'foto.jpg')->post(sprintf('http://127.0.0.1:%d/login', $port));

        expect($response->status())->toBe(419);
    } finally {
        $server->signal(SIGTERM);
        $server->wait();
    }

    expect(@stream_socket_client('tcp://127.0.0.1:'.$port, timeout: 1))->toBeFalse();
});
