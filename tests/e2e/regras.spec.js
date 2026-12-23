/* O que o roteiro gravado não mostra: recusas, limites de foto, acesso, teclado, temas, 375 px e LGPD. */
import { copyFileSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { expect, test } from '@playwright/test';
import { URL_BASE, auditar, campoData, cpfValido, entrar, enviarFotos, gerarFoto, graves, preencherVistoria, semRolagemLateral, subirSistema, vigiar } from './apoio.js';

test.describe.configure({ mode: 'serial' });

const registro = { pedidos: [], externos: [], errosDePagina: [], axe: [] };
let sistema;

test.beforeAll(async () => {
    sistema = await subirSistema();
});

test.afterAll(async () => {
    mkdirSync('test-results', { recursive: true });
    writeFileSync('test-results/evidencias-regras.json', JSON.stringify({ pedidos: registro.pedidos.length, externos: registro.externos, errosDePagina: registro.errosDePagina, axe: registro.axe }, null, 2));
    await sistema?.derrubar();
});

async function abrir(browser, opcoes = {}) {
    const contexto = await browser.newContext({ viewport: { width: 1280, height: 800 }, colorScheme: 'light', acceptDownloads: true, ...opcoes });
    vigiar(contexto, registro);
    const pagina = await contexto.newPage();
    pagina.on('dialog', (dialogo) => dialogo.accept());

    return { contexto, pagina };
}

test('visitante e atendente não passam da porta', async ({ browser }) => {
    const visitante = await abrir(browser);

    for (const rota of ['/', '/hoje', '/disponibilidade', '/locacoes', '/locacoes/1', '/locacoes/1/contrato', '/locacoes/1/retirada', '/clientes', '/clientes/1', '/frota', '/manutencoes', '/multas', '/tarifas', '/usuarios', '/fotos/1', '/settings/profile']) {
        await visitante.pagina.goto(rota);
        expect(new URL(visitante.pagina.url()).pathname, rota).toBe('/login');
    }

    expect((await visitante.pagina.goto('/register')).status()).toBe(404);
    const logs = await visitante.pagina.goto('/log-viewer');
    console.log(`visitante em /log-viewer: ${logs.status()} ${new URL(visitante.pagina.url()).pathname}`);
    expect(logs.status() === 403 || new URL(visitante.pagina.url()).pathname === '/login').toBe(true);
    console.log('visitante: 16 rotas vão para /login; /register 404');
    await visitante.contexto.close();

    const atendente = await abrir(browser);
    await entrar(atendente.pagina, 'atendente@example.com');
    const menu = atendente.pagina.getByRole('navigation', { name: 'Menu principal' });
    await expect(menu).not.toContainText('Tarifas');
    await expect(menu).not.toContainText('Usuários');

    for (const rota of ['/tarifas', '/usuarios', '/log-viewer']) {
        const resposta = await atendente.pagina.goto(rota);
        expect(resposta.status(), rota).toBe(403);
        console.log(`atendente em ${rota}: ${resposta.status()}`);
    }

    await atendente.pagina.goto('/clientes/1');
    await expect(atendente.pagina.getByRole('button', { name: 'Salvar alterações' })).toBeVisible();
    await expect(atendente.pagina.getByRole('button', { name: 'Exportar dados' })).toHaveCount(0);
    await expect(atendente.pagina.getByRole('button', { name: 'Anonimizar cliente' })).toHaveCount(0);
    console.log('atendente: ficha sem Exportar e sem Anonimizar');
    await atendente.contexto.close();
});

test('telas: axe nos dois temas, 375 px sem rolagem lateral e nada externo', async ({ browser }) => {
    const visitante = await abrir(browser);

    for (const esquema of ['light', 'dark']) {
        await visitante.pagina.emulateMedia({ colorScheme: esquema });

        for (const rota of ['/login', '/forgot-password']) {
            await visitante.pagina.goto(rota);
            await auditar(visitante.pagina, `${rota} (${esquema})`, registro);
        }
    }

    await visitante.contexto.close();

    const { contexto, pagina } = await abrir(browser);
    await entrar(pagina);
    const id = (sql) => sistema.consultar(sql)[0].id;
    const reservada = id("select id from rentals where status = 'reserved' order by id");
    const encerrada = id("select id from rentals where status = 'closed' order by id");
    const atrasada = id("select id from rentals where status = 'open' and ends_at <= datetime('now', 'localtime')");
    const rotas = ['/hoje', '/disponibilidade', '/locacoes', '/locacoes/nova', `/locacoes/${reservada}`, `/locacoes/${reservada}/retirada`, `/locacoes/${atrasada}/devolucao`, `/locacoes/${encerrada}`, `/locacoes/${encerrada}/contrato`, '/clientes', '/clientes/novo', '/clientes/1', '/frota', '/manutencoes', '/multas', '/tarifas', '/usuarios', '/settings/profile', '/settings/security', '/settings/appearance'];
    const rolam = [];

    for (const [largura, esquema] of [[1440, 'light'], [1440, 'dark'], [375, 'light'], [375, 'dark']]) {
        await pagina.setViewportSize({ width: largura, height: 900 });
        await pagina.emulateMedia({ colorScheme: esquema });

        for (const rota of rotas) {
            const resposta = await pagina.goto(rota);
            await pagina.waitForLoadState('networkidle');
            const status = resposta.status();
            await auditar(pagina, `${rota} ${largura} (${esquema})${status === 200 ? '' : ` status ${status}`}`, registro);

            if (!(await semRolagemLateral(pagina))) {
                rolam.push(`${rota} ${largura} ${esquema}`);
            }
        }
    }

    console.log(`axe: ${rotas.length} telas em 1440 e 375 px, claro e escuro`);
    console.log(`rolagem lateral: ${rolam.length === 0 ? 'nenhuma' : rolam.join(', ')}`);
    expect.soft(rolam).toEqual([]);

    // O visualizador de logs é do pacote opcodesio/log-viewer: fica fora do axe, mas não pode chamar ninguém de fora.
    await pagina.setViewportSize({ width: 1280, height: 800 });
    expect((await pagina.goto('/log-viewer')).status()).toBe(200);
    await pagina.waitForLoadState('networkidle');
    await pagina.waitForTimeout(1500);
    console.log(`log-viewer aberto pelo gerente; requisições externas até aqui: ${registro.externos.length}`);
    await contexto.close();
});

test('teclado e prefers-reduced-motion', async ({ browser }) => {
    const { contexto, pagina } = await abrir(browser);
    const foco = () => pagina.evaluate(() => document.activeElement?.getAttribute('name') || document.activeElement?.textContent.trim().slice(0, 40));
    const tabAte = async (alvo, limite = 60) => {
        for (let i = 0; i < limite; i++) {
            if (await alvo.evaluate((elemento) => elemento === document.activeElement)) {
                return;
            }
            await pagina.keyboard.press('Tab');
        }
        throw new Error(`Tab não chegou ao alvo; parou em ${await foco()}`);
    };

    await pagina.goto('/login');
    await tabAte(pagina.getByLabel(/e-?mail/i));
    await pagina.keyboard.type('gerente@example.com');
    await tabAte(pagina.getByLabel(/senha/i).first());
    await pagina.keyboard.type('demonstracao');
    await pagina.keyboard.press('Enter');
    await pagina.waitForURL('**/hoje');
    console.log('login só com teclado: ok');

    const semFoco = [];
    const fora = [];

    for (const rota of ['/hoje', '/disponibilidade', '/locacoes/nova', '/clientes', '/multas', '/frota']) {
        await pagina.goto(rota);
        await pagina.waitForLoadState('networkidle');
        const total = await pagina.evaluate(() => {
            const alvos = [...document.querySelectorAll('a[href], button, input:not([type=hidden]), select, textarea, summary')].filter((e) => !e.disabled && e.checkVisibility({ visibilityProperty: true }) && !e.closest('dialog:not([open]), [inert]'));
            alvos.forEach((e) => e.setAttribute('data-alvo', ''));

            return alvos.length;
        });

        for (let i = 0; i < total * 2 + 30; i++) {
            await pagina.keyboard.press('Tab');
            const problema = await pagina.evaluate(() => {
                const e = document.activeElement;

                if (!e || e === document.body) {
                    return null;
                }

                e.setAttribute('data-visto', '');

                // Botão do calendário dentro do campo de data: o anel é o nativo, no ícone, e o campo não o informa.
                if (e.matches('input[type=date], input[type=datetime-local]') && !e.matches(':focus-visible')) {
                    return null;
                }
                const visivel = [e, e.closest('label'), e.nextElementSibling].filter(Boolean).some((alvo) => {
                    const estilo = getComputedStyle(alvo);

                    return (estilo.outlineStyle !== 'none' && parseFloat(estilo.outlineWidth) > 0) || estilo.boxShadow !== 'none';
                });

                return visivel ? null : `${e.tagName.toLowerCase()} ${e.getAttribute('aria-label') || e.textContent.trim().slice(0, 30) || e.type}`;
            });

            if (problema && !semFoco.includes(`${rota}: ${problema}`)) {
                semFoco.push(`${rota}: ${problema}`);
            }
        }

        const faltam = await pagina.evaluate(() => [...document.querySelectorAll('[data-alvo]:not([data-visto])')].map((e) => `${e.tagName.toLowerCase()} ${e.getAttribute('aria-label') || e.textContent.trim().slice(0, 30) || e.type}`));
        console.log(`teclado em ${rota}: ${total - faltam.length} de ${total} controles alcançados`);
        fora.push(...faltam.map((f) => `${rota}: ${f}`));
    }

    console.log(`sem foco visível: ${semFoco.length === 0 ? 'nenhum' : semFoco.join('; ')}`);
    console.log(`fora do Tab: ${fora.length === 0 ? 'nenhum' : fora.join('; ')}`);
    expect.soft(semFoco).toEqual([]);
    expect.soft(fora).toEqual([]);

    // Diálogo: abre com Enter, leva o foco para dentro, fecha com Esc e devolve o foco.
    await pagina.goto('/multas');
    const botao = pagina.getByRole('button', { name: 'Lançar multa' }).first();
    await tabAte(botao);
    await pagina.keyboard.press('Enter');
    await expect(pagina.getByRole('dialog')).toBeVisible();
    await expect.poll(() => pagina.evaluate(() => Boolean(document.activeElement.closest('dialog')))).toBe(true);
    await pagina.keyboard.press('Escape');
    await expect(pagina.getByRole('dialog')).toBeHidden();
    await expect(botao).toBeFocused();
    console.log('diálogo de multa: foco entra, Esc fecha, foco volta ao botão');

    // Reserva inteira sem mouse.
    await pagina.goto('/locacoes/nova');
    await tabAte(pagina.getByLabel('Cliente'));
    await pagina.keyboard.press('ArrowDown');

    if ((await pagina.getByLabel('Cliente').inputValue()) === '') {
        const nome = await pagina.getByLabel('Cliente').locator('option').nth(1).innerText();
        await pagina.keyboard.type(nome.slice(0, 6));
    }

    const digitarData = async (rotulo, valor) => {
        const [, ano, mes, dia, hora, minuto] = valor.match(/(\d+)-(\d+)-(\d+)T(\d+):(\d+)/);
        await tabAte(pagina.getByLabel(rotulo));
        await pagina.keyboard.type(dia + mes + ano);
        await pagina.keyboard.press('ArrowRight');
        await pagina.keyboard.type(hora + minuto);
        await expect(pagina.getByLabel(rotulo)).toHaveValue(valor);
    };
    await digitarData('Início', `${campoData(20).slice(0, 10)}T10:00`);
    await digitarData('Fim', `${campoData(21).slice(0, 10)}T10:00`);
    await tabAte(pagina.getByLabel('Veículo'));
    await pagina.keyboard.type('Fiat');
    await tabAte(pagina.getByRole('button', { name: 'Reservar' }));
    await pagina.keyboard.press('Enter');
    await expect(pagina.getByText(/Reserva nº \d+ criada/)).toBeVisible();
    console.log(`reserva só com teclado: ${await pagina.getByText(/Reserva nº \d+ criada/).innerText()}`);
    await contexto.close();

    const duracoes = async (movimento) => {
        const sessao = await abrir(browser, { reducedMotion: movimento });
        await entrar(sessao.pagina);
        await sessao.pagina.goto('/multas');
        await sessao.pagina.getByRole('button', { name: 'Lançar multa' }).first().click();
        await expect(sessao.pagina.getByRole('dialog')).toBeVisible();
        const maior = await sessao.pagina.evaluate(() => Math.max(...[...document.querySelectorAll('*')].flatMap((e) => [null, '::before', '::after', '::backdrop'].flatMap((pseudo) => {
            const estilo = getComputedStyle(e, pseudo);

            return `${estilo.animationDuration},${estilo.transitionDuration}`.split(',').map((d) => parseFloat(d) || 0);
        }))));
        await sessao.contexto.close();

        return maior;
    };
    const [normal, reduzido] = [await duracoes('no-preference'), await duracoes('reduce')];
    console.log(`maior animação ou transição: ${normal}s sem preferência, ${reduzido}s com reduce`);
    expect(reduzido).toBeLessThanOrEqual(0.01);
});

test('cliente, CNH vencida, limites de foto, um minuto, manutenção e LGPD', async ({ browser }) => {
    const { contexto, pagina } = await abrir(browser);
    await entrar(pagina);
    const cpf = cpfValido('390533447');
    const cnh = '12345678900';

    const cadastrar = async (nome, documento, validade) => {
        await pagina.goto('/clientes/novo');
        await pagina.getByLabel('Nome completo').fill(nome);
        await pagina.getByLabel('CPF').fill(documento);
        await pagina.getByLabel('Nascimento').fill('1988-03-10');
        await pagina.getByLabel('Telefone').fill('(11) 90000-1111');
        await pagina.getByLabel('E-mail').fill('titular.teste@example.com');
        await pagina.getByLabel('Número da CNH').fill(cnh);
        await pagina.getByLabel('Categoria da CNH').selectOption('B');
        await pagina.getByLabel('Validade da CNH').fill(validade);
        await pagina.getByRole('button', { name: 'Cadastrar' }).click();
    };

    await cadastrar('Titular Um Teste', cpf, campoData(-30).slice(0, 10));
    await expect(pagina.getByText('Cliente cadastrado.')).toBeVisible();
    const titular = Number(pagina.url().split('/').pop());

    await cadastrar('Outro Nome', cpf, campoData(300).slice(0, 10));
    await expect(pagina.getByText('Já existe cliente com este CPF.')).toBeVisible();
    console.log('CPF repetido: recusado');

    await pagina.goto('/clientes');
    await pagina.getByLabel('Buscar por nome ou CPF completo').fill(cpf);
    await expect(pagina.locator('tbody tr')).toHaveCount(1);
    await expect(pagina.locator('tbody tr')).toContainText('Titular Um Teste');
    expect(registro.pedidos.some((url) => url.includes(cpf))).toBe(false);
    console.log('busca por CPF completo: 1 resultado, CPF fora das URLs');

    const bruto = sistema.consultar('select cpf, cnh_number from customers where id = ?', titular)[0];
    expect(bruto.cpf).not.toContain(cpf);
    expect(bruto.cnh_number).not.toContain(cnh);
    console.log(`coluna cpf no banco: ${bruto.cpf.slice(0, 24)}... (cifrada)`);

    // Reserva de um carro livre agora, para a retirada.
    const carro = sistema.consultar("select id, odometer_km from vehicles where model = 'T-Cross'")[0];
    await pagina.goto(`/locacoes/nova?veiculo=${carro.id}&inicio=${campoData(0)}&fim=${campoData(1)}`);
    await pagina.getByLabel('Cliente').selectOption(String(titular));
    await pagina.getByRole('button', { name: 'Reservar' }).click();
    await expect(pagina.getByText(/Reserva nº \d+ criada/)).toBeVisible();
    const reserva = Number((await pagina.getByText(/Reserva nº \d+ criada/).innerText()).match(/nº (\d+)/)[1]);

    // Limites de foto, com o servidor como o README manda subir.
    const apoio = await contexto.newPage();
    const gerar = (nome, bytes, qualidade) => gerarFoto(apoio, join(sistema.pasta, nome), { rotulo: nome, bytes, cor: '#334155', qualidade });
    const normal = await gerar('normal.jpg', 3_600_000);
    const quaseNoLimite = await gerar('quase-8mb.jpg', 8_300_000);
    const acima = await gerar('acima-8mb.jpg', 8_700_000);
    const acimaDoPhp = await gerar('11mb.jpg', 11_000_000, 0.98);
    await apoio.close();
    // Cópias com outro nome: escolher duas vezes o mesmo arquivo não dispara o envio.
    const quatro = [1, 2, 3, 4].map((n) => {
        const caminho = join(sistema.pasta, `carro-${n}.jpg`);
        copyFileSync(normal.caminho, caminho);

        return { caminho };
    });
    expect(quaseNoLimite.bytes).toBeLessThanOrEqual(8192 * 1024);
    expect(acima.bytes).toBeGreaterThan(8192 * 1024);
    expect(acimaDoPhp.bytes).toBeGreaterThan(10 * 1024 * 1024);

    await pagina.goto(`/locacoes/${reserva}/retirada`);
    await expect(pagina.getByText(/CNH/).first()).toBeVisible();
    console.log(`retirada com CNH vencida: ${(await pagina.locator('.notice-attention').first().innerText()).replace(/\s+/g, ' ')}`);
    await preencherVistoria(pagina, { km: carro.odometer_km, combustivel: 8 });
    await enviarFotos(pagina, [quaseNoLimite]);
    console.log(`foto de ${quaseNoLimite.bytes} bytes: aceita`);

    for (const foto of [acima, acimaDoPhp]) {
        await pagina.getByLabel('Tirar ou escolher uma foto').setInputFiles(foto.caminho);
        const erro = pagina.locator('.field-error').first();
        await expect(erro).toBeVisible({ timeout: 30_000 });
        console.log(`foto de ${foto.bytes} bytes: ${await erro.innerText()}`);
        await expect(pagina.locator('img[alt^="Foto "]')).toHaveCount(1);
        await pagina.reload();
        await preencherVistoria(pagina, { km: carro.odometer_km, combustivel: 8 });
        await enviarFotos(pagina, [quaseNoLimite]);
    }

    await enviarFotos(pagina, quatro.slice(0, 3), 1);
    await pagina.getByRole('button', { name: 'Concluir retirada' }).click();
    await expect(pagina.getByRole('alert').filter({ hasText: /CNH/ })).toBeVisible();
    expect(sistema.consultar('select status from rentals where id = ?', reserva)[0].status).toBe('reserved');
    console.log('CNH vencida: retirada recusada, locação continua reservada');

    await pagina.goto(`/clientes/${titular}`);
    await pagina.getByLabel('Validade da CNH').fill(campoData(300).slice(0, 10));
    await pagina.getByRole('button', { name: 'Salvar alterações' }).click();
    await expect(pagina.getByText('Cadastro atualizado.')).toBeVisible();
    await pagina.goto(`/locacoes/${reserva}/retirada`);
    await preencherVistoria(pagina, { km: carro.odometer_km, combustivel: 8 });
    await enviarFotos(pagina, quatro);
    await pagina.getByRole('button', { name: 'Concluir retirada' }).click();
    await pagina.waitForURL(`**/locacoes/${reserva}/contrato`, { timeout: 90_000 });
    const retirouEm = Date.now();

    await pagina.goto(`/locacoes/${reserva}/devolucao`);
    const cedo = pagina.getByText('A devolução exige ao menos um minuto depois da retirada.');
    await expect(cedo).toBeVisible();
    console.log('devolução no mesmo minuto: recusada');

    // Exportar e anonimizar: quem está com o carro não pode ser apagado.
    await pagina.goto(`/clientes/${titular}`);
    const [download] = await Promise.all([pagina.waitForEvent('download'), pagina.getByRole('button', { name: 'Exportar dados' }).click()]);
    const exportado = readFileSync(await download.path(), 'utf8');
    expect(JSON.parse(exportado)).toBeTruthy();
    expect(exportado).toContain('Titular Um Teste');
    console.log(`exportação: ${download.suggestedFilename()}, ${exportado.length} bytes, chaves ${Object.keys(JSON.parse(exportado)).join(', ')}`);
    await pagina.getByRole('button', { name: 'Anonimizar cliente' }).click();
    const recusa = pagina.locator('.notice-danger').first();
    await expect(recusa).toBeVisible();
    console.log(`anonimizar com carro na rua: ${await recusa.innerText()}`);

    // Alterar período, trocar de carro e cancelar; o período volta a ficar livre.
    const futuro = sistema.consultar("select r.id from rentals r join vehicles v on v.id = r.vehicle_id where v.model = 'Mobi' and r.status = 'reserved' order by r.starts_at desc")[0].id;
    await pagina.goto(`/locacoes/${futuro}`);
    await pagina.getByLabel('Fim').fill(`${campoData(22).slice(0, 10)}T10:00`);
    await pagina.getByRole('button', { name: 'Gravar período' }).click();
    await expect.poll(() => sistema.consultar('select ends_at from rentals where id = ?', futuro)[0].ends_at).toContain(campoData(22).slice(0, 10));
    const antes = sistema.consultar('select vehicle_id from rentals where id = ?', futuro)[0].vehicle_id;
    await pagina.getByLabel('Novo veículo, livre no período').selectOption({ index: 1 });
    await pagina.getByRole('button', { name: 'Trocar' }).click();
    await expect.poll(() => sistema.consultar('select vehicle_id from rentals where id = ?', futuro)[0].vehicle_id).not.toBe(antes);
    await pagina.getByRole('button', { name: 'Cancelar reserva' }).click();
    await expect.poll(() => sistema.consultar('select status from rentals where id = ?', futuro)[0].status).toBe('cancelled');
    console.log('reserva: período alterado, carro trocado e cancelada pela ficha');

    // Manutenção em cima de reserva é recusada; em data livre, tira o carro da busca.
    const hb20 = sistema.consultar("select r.vehicle_id as id, v.plate, r.starts_at, r.ends_at from rentals r join vehicles v on v.id = r.vehicle_id where v.model = 'HB20' and r.status = 'reserved'")[0];
    const agendar = async (inicio, fim) => {
        await pagina.goto('/manutencoes');
        await pagina.getByRole('button', { name: 'Agendar manutenção' }).first().click();
        const dialogo = pagina.getByRole('dialog');
        await dialogo.getByLabel('Veículo').selectOption(String(hb20.id));
        await dialogo.getByLabel('Tipo de serviço').fill('Pneus');
        await dialogo.getByLabel('Início').fill(inicio);
        await dialogo.getByLabel('Fim previsto').fill(fim);
        await dialogo.getByRole('button', { name: 'Agendar', exact: true }).click();

        return dialogo;
    };
    const emCima = await agendar(hb20.starts_at.slice(0, 16).replace(' ', 'T'), hb20.ends_at.slice(0, 16).replace(' ', 'T'));
    await expect(emCima.getByText(/indisponível/i)).toBeVisible();
    console.log(`manutenção sobre reserva: ${await emCima.getByText(/indisponível/i).innerText()}`);
    const livre = await agendar(campoData(40), campoData(41));
    await expect(livre).toBeHidden();
    await pagina.goto('/disponibilidade');
    await pagina.getByLabel('Início').fill(campoData(40, 1));
    await pagina.getByLabel('Fim').fill(campoData(40, 3));
    await pagina.getByRole('button', { name: 'Buscar' }).click();
    const livres = pagina.getByRole('region', { name: 'Carros livres' });
    await expect(livres).toBeVisible();
    await expect(livres).not.toContainText(hb20.plate);
    console.log('manutenção agendada: carro fora da busca no período');
    await pagina.goto('/manutencoes');
    await pagina.getByRole('row').filter({ hasText: 'Pneus' }).getByRole('button', { name: /Concluir/ }).click();
    const conclusao = pagina.getByRole('dialog');

    if (await conclusao.isVisible({ timeout: 3000 })) {
        await conclusao.getByLabel('Custo (R$)').fill('100,00');
        await conclusao.getByLabel('Quilometragem na saída da oficina').fill('10500');
        await conclusao.getByRole('button', { name: 'Concluir manutenção' }).click();
    }

    const orientacao = pagina.getByText(/cancel/i).filter({ hasText: /começou/i });
    await expect(orientacao.first()).toBeVisible();
    console.log(`concluir antes de começar: ${await orientacao.first().innerText()}`);

    // Depois de um minuto, devolve e anonimiza.
    await pagina.waitForTimeout(Math.max(0, 62_000 - (Date.now() - retirouEm)));
    await pagina.goto(`/locacoes/${reserva}/devolucao`);
    await preencherVistoria(pagina, { km: carro.odometer_km + 10, combustivel: 8 });
    await enviarFotos(pagina, quatro);
    await pagina.getByRole('button', { name: 'Concluir devolução' }).click();
    await expect(pagina.getByText('Carro devolvido.')).toBeVisible({ timeout: 90_000 });
    await pagina.goto(`/clientes/${titular}`);
    await pagina.getByRole('button', { name: 'Anonimizar cliente' }).click();
    await expect(pagina.getByText(`Cliente nº ${titular} anonimizado.`)).toBeVisible();
    const sobra = sistema.consultar('select * from customers where id = ?', titular)[0];
    const trilha = JSON.stringify(sistema.consultar('select * from audits'));
    const linha = JSON.stringify(sobra);

    for (const dado of ['Titular Um Teste', 'titular.teste@example.com', '90000-1111', '1988-03-10', cpf, cnh]) {
        expect(linha, `customers: ${dado}`).not.toContain(dado);
        expect(trilha, `audits: ${dado}`).not.toContain(dado);
    }

    await pagina.goto(`/locacoes/${reserva}/contrato`);
    await expect(pagina.getByRole('heading', { name: 'Contrato de locação de veículo' })).toBeVisible();
    await expect(pagina.locator('body')).not.toContainText('Titular Um Teste');
    console.log('anonimizado: sem dado pessoal em customers nem audits; contrato continua, sem identificação');

    // CPF e CNH fora dos logs; o acesso ficou registrado no canal lgpd.
    const lgpd = sistema.logs('lgpd');
    const todos = sistema.logs('');
    expect(lgpd.length).toBeGreaterThan(0);
    expect(todos).not.toContain(cpf);
    expect(todos).not.toContain(cnh);
    console.log(`canal lgpd: ${lgpd.trim().split('\n').length} linhas; CPF e CNH em nenhum log. Última: ${lgpd.trim().split('\n').pop().replace(/^\[[^\]]+\] /, '')}`);

    const sobrepostas = sistema.consultar(`
        with ocupacoes as (
            select 'r' || id as chave, vehicle_id, starts_at, ends_at from rentals where status <> 'cancelled'
            union all select 'm' || id, vehicle_id, starts_at, ends_at from maintenances
        )
        select count(*) n from ocupacoes a join ocupacoes b on a.vehicle_id = b.vehicle_id and a.chave < b.chave and a.starts_at < b.ends_at and b.starts_at < a.ends_at`)[0].n;
    expect(sobrepostas).toBe(0);
    console.log('sobreposições no banco ao fim: 0');
    await contexto.close();
});

test('nada externo, sem erro de script e sem violação grave no axe', () => {
    console.log(`requisições: ${registro.pedidos.length}, externas: ${registro.externos.length}, erros de script: ${registro.errosDePagina.length}`);
    expect(registro.externos).toEqual([]);
    expect(registro.errosDePagina).toEqual([]);
    expect(graves(registro)).toEqual([]);
    expect(registro.pedidos.every((url) => url.startsWith(URL_BASE))).toBe(true);
});
