import { execFileSync, spawn } from 'node:child_process';
import { existsSync, mkdirSync, mkdtempSync, readdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { connect } from 'node:net';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { DatabaseSync } from 'node:sqlite';
import AxeBuilder from '@axe-core/playwright';
import { expect } from '@playwright/test';

// Cada worker do Playwright sobe o próprio servidor, na porta seguinte.
export const PORTA = Number(process.env.E2E_PORTA ?? 4580) + Number(process.env.TEST_PARALLEL_INDEX ?? 0);
export const URL_BASE = `http://127.0.0.1:${PORTA}`;

/** Só abre a conexão: o fetch do Node 24 lança setTypeOfService EINVAL, fora do catch, se o servidor cai no meio. */
function portaOcupada(porta) {
    return new Promise((resolver) => {
        const conexao = connect(porta, '127.0.0.1', () => {
            conexao.destroy();
            resolver(true);
        }).on('error', () => resolver(false));
    });
}

/**
 * Sobe o fleetdue:servir com banco e storage temporários, que somem no fim. Os dados são os do roteiro,
 * "telas" (listas cheias e textos longos) ou "vazio" (só a conta do gerente).
 */
export async function subirSistema({ porta = PORTA, dados = 'roteiro' } = {}) {
    const url = `http://127.0.0.1:${porta}`;
    const pasta = mkdtempSync(join(existsSync('/private/tmp') ? '/private/tmp' : tmpdir(), 'fleetdue-'));
    const storage = join(pasta, 'storage');

    for (const sub of ['app/private', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs']) {
        mkdirSync(join(storage, sub), { recursive: true });
    }

    const banco = join(pasta, 'banco.sqlite');
    writeFileSync(banco, '');

    // O php -S não preenche $_ENV, e sem isso o LARAVEL_STORAGE_PATH vale só no terminal: fotos e logs
    // do servidor cairiam no storage do projeto. O ini extra entra junto com os do PHP instalado.
    writeFileSync(join(pasta, 'e2e.ini'), 'variables_order=EGPCS\n');

    const env = { ...process.env, APP_ENV: 'e2e', DB_DATABASE: banco, LARAVEL_STORAGE_PATH: storage, PHP_INI_SCAN_DIR: `:${pasta}` };
    const php = (...args) => execFileSync('php', args, { env, stdio: 'pipe' });

    php('artisan', 'migrate', '--force');

    if (dados === 'vazio') {
        php('artisan', 'db:seed', '--class=RolesSeeder', '--force');
        php('artisan', 'tinker', '--execute', "App\\Models\\User::factory()->create(['name' => 'Gerente', 'email' => 'gerente@example.com', 'password' => 'demonstracao'])->assignRole('Gerente');");
    } else {
        php('artisan', 'db:seed', '--class=DemoSeeder', '--force');
        php('tests/e2e/preparar.php', dados);
    }

    if (await portaOcupada(porta)) {
        rmSync(pasta, { recursive: true, force: true });
        throw new Error(`A porta ${porta} já está ocupada.`);
    }

    // detached: o PHP sobe num processo filho, e o grupo inteiro é encerrado no fim.
    const servidor = spawn('php', ['artisan', 'fleetdue:servir', '--host=127.0.0.1', `--port=${porta}`, '--tries=0', '--no-reload'], { env, detached: true, stdio: 'ignore' });
    const matar = () => {
        try {
            process.kill(-servidor.pid, 'SIGTERM');
        } catch {
            // já encerrou
        }
    };
    process.once('exit', matar);

    await expect.poll(() => fetch(`${url}/up`).then((resposta) => resposta.status, () => 0), { timeout: 20_000 }).toBe(200);

    return {
        url,
        pasta,
        storage,
        consultar(sql, ...valores) {
            // Espera quem está gravando, como o sistema faz (busy_timeout).
            const conexao = new DatabaseSync(banco, { readOnly: true, timeout: 5000 });

            try {
                return conexao.prepare(sql).all(...valores);
            } finally {
                conexao.close();
            }
        },
        logs(prefixo) {
            return readdirSync(join(storage, 'logs'))
                .filter((arquivo) => arquivo.startsWith(prefixo))
                .map((arquivo) => readFileSync(join(storage, 'logs', arquivo), 'utf8'))
                .join('');
        },
        async derrubar() {
            matar();
            // O próximo arquivo sobe outro servidor na mesma porta: espera este soltar.
            await expect.poll(() => portaOcupada(porta), { timeout: 10_000 }).toBe(false);
            rmSync(pasta, { recursive: true, force: true });
        },
    };
}

/** Tudo o que o navegador pediu, para provar que nada saiu do próprio servidor. */
export function vigiar(contexto, registro) {
    contexto.on('request', (pedido) => {
        const url = new URL(pedido.url());

        if (['data:', 'blob:'].includes(url.protocol)) {
            return;
        }

        registro.pedidos.push(pedido.url());

        if (url.hostname !== '127.0.0.1') {
            registro.externos.push(pedido.url());
        }
    });
    contexto.on('weberror', (erro) => registro.errosDePagina.push(erro.error().message));
}

export async function entrar(pagina, email = 'gerente@example.com') {
    await pagina.goto('/login');
    await pagina.getByLabel(/e-?mail/i).fill(email);
    await pagina.getByLabel(/senha/i).first().fill('demonstracao');
    await pagina.locator('form button[type=submit]').first().click();
    await pagina.waitForURL('**/hoje');
}

export async function auditar(pagina, tela, registro) {
    const { violations } = await new AxeBuilder({ page: pagina }).analyze();

    registro.axe.push({
        tela,
        violacoes: violations.map((violacao) => ({ id: violacao.id, impacto: violacao.impact, onde: violacao.nodes.slice(0, 3).map((no) => no.target.join(' ')) })),
    });
}

export function graves(registro) {
    return registro.axe.flatMap(({ tela, violacoes }) => violacoes.filter((v) => ['serious', 'critical'].includes(v.impacto)).map((v) => `${tela}: ${v.id} ${v.onde.join(' | ')}`));
}

/** Data e hora no formato do campo datetime-local, no fuso da máquina. */
export function campoData(dias = 0, horas = 0) {
    const data = new Date(Date.now() + dias * 86_400_000 + horas * 3_600_000);
    const dois = (n) => String(n).padStart(2, '0');

    return `${data.getFullYear()}-${dois(data.getMonth() + 1)}-${dois(data.getDate())}T${dois(data.getHours())}:${dois(data.getMinutes())}`;
}

export function cpfValido(base) {
    const digitos = base.split('').map(Number);

    for (let passo = 0; passo < 2; passo++) {
        const soma = digitos.reduce((total, digito, indice) => total + digito * (digitos.length + 1 - indice), 0);
        digitos.push(((soma * 10) % 11) % 10);
    }

    return digitos.join('');
}

/**
 * JPEG de 4000 x 3000 com ruído, gerado no navegador, com o peso pedido. A intensidade do ruído é
 * ajustada por busca binária. Com orientacao6, o arquivo sai deitado e com a marca EXIF de rotação,
 * como o de um celular segurado em pé.
 */
export async function gerarFoto(pagina, caminho, { rotulo, bytes, cor, orientacao6 = false, qualidade = 0.92 }) {
    const base64 = await pagina.evaluate(async ({ rotulo, bytes, cor, orientacao6, qualidade }) => {
        const [largura, altura] = [4000, 3000];
        const tela = new OffscreenCanvas(largura, altura);
        const ctx = tela.getContext('2d', { willReadFrequently: true });
        const [w, h] = orientacao6 ? [altura, largura] : [largura, altura];

        if (orientacao6) {
            ctx.translate(0, altura);
            ctx.rotate(-Math.PI / 2);
        }

        ctx.fillStyle = '#c9d1d9';
        ctx.fillRect(0, 0, w, h);
        ctx.fillStyle = '#6b7280';
        ctx.fillRect(0, h * 0.68, w, h * 0.32);
        ctx.fillStyle = cor;
        ctx.beginPath();
        ctx.roundRect(w * 0.12, h * 0.42, w * 0.76, h * 0.24, 120);
        ctx.roundRect(w * 0.28, h * 0.27, w * 0.42, h * 0.2, 160);
        ctx.fill();
        ctx.fillStyle = '#111827';

        for (const x of [0.27, 0.73]) {
            ctx.beginPath();
            ctx.arc(w * x, h * 0.67, Math.min(w, h) * 0.085, 0, Math.PI * 2);
            ctx.fill();
        }

        ctx.textAlign = 'center';
        ctx.font = `bold ${Math.round(w * 0.065)}px sans-serif`;
        ctx.fillText(rotulo, w / 2, h * 0.13);
        ctx.font = `${Math.round(w * 0.035)}px sans-serif`;
        ctx.fillText('imagem gerada para teste', w / 2, h * 0.19);

        const limpa = ctx.getImageData(0, 0, largura, altura);
        const ruido = new Int8Array(limpa.data.length);

        for (let i = 0; i < ruido.length; i++) {
            ruido[i] = (Math.random() * 256) | 0;
        }

        const codificar = async (intensidade) => {
            const imagem = new ImageData(new Uint8ClampedArray(limpa.data), largura, altura);

            for (let i = 0; i < imagem.data.length; i += 4) {
                imagem.data[i] += (ruido[i] * intensidade) / 128;
                imagem.data[i + 1] += (ruido[i + 1] * intensidade) / 128;
                imagem.data[i + 2] += (ruido[i + 2] * intensidade) / 128;
            }

            ctx.putImageData(imagem, 0, 0);

            return tela.convertToBlob({ type: 'image/jpeg', quality: qualidade });
        };

        let [menor, maior, arquivo] = [0, 128, null];

        for (let tentativa = 0; tentativa < 18; tentativa++) {
            const intensidade = (menor + maior) / 2;
            arquivo = await codificar(intensidade);

            if (Math.abs(arquivo.size - bytes) < bytes * 0.007) {
                break;
            }

            [menor, maior] = arquivo.size < bytes ? [intensidade, maior] : [menor, intensidade];
        }

        return new Promise((resolver) => {
            const leitor = new FileReader();
            leitor.onload = () => resolver(leitor.result.split(',')[1]);
            leitor.readAsDataURL(arquivo);
        });
    }, { rotulo, bytes, cor, orientacao6, qualidade });

    let jpeg = Buffer.from(base64, 'base64');

    if (orientacao6) {
        // APP1 com um TIFF mínimo: uma entrada, Orientation (0x0112) = 6.
        const exif = Buffer.from('457869660000' + '49492a0008000000' + '0100' + '120103000100000006000000' + '00000000', 'hex');
        const marca = Buffer.from([0xff, 0xe1, 0, exif.length + 2]);
        jpeg = Buffer.concat([jpeg.subarray(0, 2), marca, exif, jpeg.subarray(2)]);
    }

    writeFileSync(caminho, jpeg);

    const [largura, altura] = JSON.parse(execFileSync('php', ['-r', 'echo json_encode(array_slice(getimagesize($argv[1]), 0, 2));', caminho]).toString());

    return { caminho, bytes: jpeg.length, largura, altura };
}

export async function enviarFotos(pagina, fotos, jaEnviadas = 0) {
    for (const [indice, foto] of fotos.entries()) {
        await pagina.getByLabel('Tirar ou escolher uma foto').setInputFiles(foto.caminho);
        const miniatura = pagina.getByAltText(`Foto ${jaEnviadas + indice + 1} da vistoria`);
        await expect(miniatura).toBeVisible({ timeout: 30_000 });
        await expect.poll(() => miniatura.evaluate((imagem) => imagem.naturalWidth)).toBeGreaterThan(0);
    }
}

export async function preencherVistoria(pagina, { km, combustivel, observacoes }) {
    await pagina.getByLabel('Quilometragem no painel').fill(String(km));
    await pagina.getByLabel('Quilometragem no painel').blur();
    await pagina.getByRole('radio', { name: String(combustivel), exact: true }).check();

    for (const item of ['Estepe', 'Macaco e chave de roda', 'Triângulo', 'Documento do veículo', 'Tapetes']) {
        await pagina.getByLabel(item).check();
    }

    if (observacoes) {
        await pagina.getByLabel('Observações (riscos, amassados, objetos)').fill(observacoes);
    }
}

export async function semRolagemLateral(pagina) {
    return pagina.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
}
