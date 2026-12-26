/*
 * Roteiro da reserva à devolução, sem janela, contra o fleetdue:servir em 127.0.0.1:4580.
 * Grava os prints e o vídeo de site/midia e confere o que só o navegador mostra.
 * Uso: npx playwright install chromium && npx vite build && npx playwright test roteiro
 */
import { execFileSync } from 'node:child_process';
import { mkdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { expect, test } from '@playwright/test';
import { auditar, campoData, entrar, enviarFotos, gerarFoto, graves, preencherVistoria, semRolagemLateral, subirSistema, vigiar } from './apoio.js';

test.describe.configure({ mode: 'serial' });

const DESKTOP = { width: 1280, height: 800 };
const CELULAR = { width: 375, height: 812 };
const MIB = 1024 * 1024;
const print = (nome) => `site/midia/${nome}.png`;
const pausa = (pagina, ms = 900) => pagina.waitForTimeout(ms);

const registro = { pedidos: [], externos: [], errosDePagina: [], axe: [] };
const fotos = [];
let sistema;

test.beforeAll(async ({ browser }) => {
    sistema = await subirSistema();

    // As 4 fotos do roteiro: tamanho de celular, três entre 3 e 6 MB e uma entre 7,5 e 8 MB.
    const pagina = await browser.newPage();
    const pedidas = [
        { rotulo: 'FRENTE', bytes: 3_700_000, cor: '#1d4ed8', orientacao6: true },
        { rotulo: 'TRASEIRA', bytes: 4_600_000, cor: '#b91c1c' },
        { rotulo: 'LATERAL ESQUERDA', bytes: 5_500_000, cor: '#047857' },
        { rotulo: 'LATERAL DIREITA', bytes: 7_930_000, cor: '#a16207' },
    ];

    for (const [indice, pedida] of pedidas.entries()) {
        fotos.push(await gerarFoto(pagina, join(sistema.pasta, `foto-${indice + 1}.jpg`), pedida));
    }

    await pagina.close();
});

test.afterAll(async () => {
    mkdirSync('test-results', { recursive: true });
    writeFileSync('test-results/evidencias-roteiro.json', JSON.stringify({ fotos: fotos.map(({ caminho, ...foto }) => foto), pedidos: registro.pedidos.length, externos: registro.externos, errosDePagina: registro.errosDePagina, axe: registro.axe }, null, 2));
    await sistema?.derrubar();
});

test('da reserva à devolução, com prints e vídeo', async ({ browser }) => {
    // O peso de cada arquivo é conferido antes de enviar.
    for (const [indice, foto] of fotos.entries()) {
        expect(statSync(foto.caminho).size).toBe(foto.bytes);
        expect([foto.largura, foto.altura]).toEqual([4000, 3000]);
        const [menor, maior] = indice === 3 ? [7.5 * MIB, 8_000_000] : [3 * MIB, 6_000_000];
        expect(foto.bytes).toBeGreaterThanOrEqual(menor);
        expect(foto.bytes).toBeLessThanOrEqual(maior);
        console.log(`foto ${indice + 1}: ${foto.bytes} bytes, ${foto.largura}x${foto.altura}`);
    }

    const trechos = [];
    let sessao;
    const gravar = async (viewport) => {
        // A janela do headless não fica mais estreita que 500 px: o celular é gravado largo e recortado depois.
        const estreito = viewport.width < 500;
        const tamanho = { width: estreito ? 500 : viewport.width, height: viewport.height };
        const contexto = await browser.newContext({ viewport, deviceScaleFactor: 2, storageState: sessao, colorScheme: 'light', recordVideo: { dir: join(sistema.pasta, 'video'), size: tamanho }, acceptDownloads: true });
        vigiar(contexto, registro);
        const pagina = await contexto.newPage();
        pagina.on('dialog', (dialogo) => dialogo.accept());

        return {
            pagina,
            async fechar() {
                sessao = await contexto.storageState();
                await contexto.close();
                trechos.push({ arquivo: await pagina.video().path(), recorte: estreito ? `crop=${viewport.width}:${viewport.height}:0:0,` : '' });
            },
        };
    };

    // 1. Login e Hoje.
    let trecho = await gravar(DESKTOP);
    let pagina = trecho.pagina;
    await pagina.goto('/login');
    await auditar(pagina, 'login', registro);
    await pausa(pagina);
    await entrar(pagina);
    await auditar(pagina, 'hoje', registro);

    // Critério 20: cada contagem do painel é a do banco.
    const aberto = "from rentals where status = 'open'";
    const esperado = {
        Retiradas: "select count(*) n from rentals where status = 'reserved' and date(starts_at) = date('now', 'localtime')",
        Atrasadas: `select count(*) n ${aberto} and ends_at <= datetime('now', 'localtime')`,
        'Não retiradas': "select count(*) n from rentals where status = 'reserved' and date(starts_at) < date('now', 'localtime')",
        Oficina: "select count(*) n from maintenances where completed_at is null and starts_at <= datetime('now', 'localtime')",
        Revisões: 'select count(*) n from vehicles where active = 1 and next_service_km is not null and odometer_km >= next_service_km',
        Multas: "select count(*) n from fines where status = 'pending'",
    };

    for (const [titulo, sql] of Object.entries(esperado)) {
        const { n } = sistema.consultar(sql)[0];
        await expect(pagina.locator('.counter-item').filter({ has: pagina.getByText(titulo, { exact: true }) }).locator('.counter-number'), titulo).toHaveText(String(n));
        console.log(`Hoje, ${titulo}: tela ${n}, banco ${n}`);
    }

    await pausa(pagina, 1800);
    await pagina.screenshot({ path: print('01-hoje') });

    // 2. Carro atrasado fica fora da busca, mesmo daqui a um mês.
    const atrasado = sistema.consultar("select r.id, v.plate, v.model from rentals r join vehicles v on v.id = r.vehicle_id where r.status = 'open' and r.ends_at <= datetime('now', 'localtime')");
    expect(atrasado).toHaveLength(1);
    const [{ id: locacaoAtrasada, plate: placaAtrasada }] = atrasado;
    const ativos = sistema.consultar('select count(*) n from vehicles where active = 1')[0].n;

    await pagina.getByRole('link', { name: 'Buscar carro livre' }).click();
    await pagina.getByLabel('Início').fill(campoData(30));
    await pagina.getByLabel('Fim', { exact: true }).fill(campoData(32));
    await pagina.getByRole('button', { name: 'Buscar' }).click();
    const livres = pagina.getByRole('region', { name: 'Carros livres' });
    await expect(livres).toBeVisible();
    await expect(livres.locator('tbody tr')).toHaveCount(ativos - 1);
    await expect(livres).not.toContainText(placaAtrasada);
    console.log(`busca daqui a 30 dias: ${ativos - 1} de ${ativos} carros; ${placaAtrasada} (atrasado) fora`);

    // 3. Busca do período que vai ser reservado.
    const inicio = campoData(0);
    const fim = campoData(1);
    await pagina.getByLabel('Início').fill(inicio);
    await pagina.getByLabel('Fim', { exact: true }).fill(fim);
    await pagina.getByRole('button', { name: 'Buscar' }).click();
    await expect(livres).toContainText('T-Cross');
    await expect(livres).not.toContainText(placaAtrasada);
    await auditar(pagina, 'disponibilidade com resultado', registro);
    await pausa(pagina, 1500);
    await pagina.screenshot({ path: print('02-disponibilidade') });

    // 4. Reserva a partir do resultado da busca.
    await pagina.getByRole('link', { name: /Reservar Volkswagen T-Cross/ }).click();
    await expect(pagina.getByLabel('Início')).toHaveValue(inicio);
    await auditar(pagina, 'nova reserva', registro);
    await pagina.getByLabel('Cliente').selectOption({ index: 3 });
    const clienteId = await pagina.getByLabel('Cliente').inputValue();
    const veiculoId = await pagina.getByLabel('Veículo').inputValue();
    await pausa(pagina);
    await pagina.getByRole('button', { name: 'Reservar' }).click();
    const aviso = pagina.getByText(/Reserva nº \d+ criada/);
    await expect(aviso).toBeVisible();
    const reserva = Number((await aviso.innerText()).match(/nº (\d+)/)[1]);
    await auditar(pagina, 'locações', registro);
    await pausa(pagina);
    await pagina.goto(`/locacoes/${reserva}`);
    await expect(pagina.getByRole('heading', { name: `Locação nº ${reserva}` })).toBeVisible();
    await auditar(pagina, 'ficha da reserva', registro);
    await pausa(pagina, 1500);
    await pagina.screenshot({ path: print('03-reserva') });

    // 5. Segunda reserva no mesmo carro e período é recusada.
    await pagina.goto(`/locacoes/nova?veiculo=${veiculoId}&inicio=${inicio}&fim=${fim}`);
    await pagina.getByLabel('Cliente').selectOption({ index: 4 });
    await pagina.getByRole('button', { name: 'Reservar' }).click();
    await expect(pagina.getByText(/Veículo indisponível/)).toBeVisible();
    console.log(`sobreposição: ${await pagina.getByText(/Veículo indisponível/).innerText()}`);
    await auditar(pagina, 'nova reserva recusada', registro);
    await pausa(pagina, 1800);
    await trecho.fechar();

    // 6. Retirada no celular, com 4 fotos.
    trecho = await gravar(CELULAR);
    pagina = trecho.pagina;
    await pagina.goto(`/locacoes/${reserva}/retirada`);
    await auditar(pagina, 'retirada vazia (375)', registro);
    const km = sistema.consultar('select odometer_km from vehicles where id = ?', Number(veiculoId))[0].odometer_km;
    await pausa(pagina);
    await preencherVistoria(pagina, { km, combustivel: 8, observacoes: 'Risco pequeno na porta traseira direita.' });
    await pausa(pagina);
    await enviarFotos(pagina, fotos.slice(0, 3));
    await pagina.getByRole('button', { name: 'Concluir retirada' }).click();
    await expect(pagina.getByText('Envie ao menos 4 fotos do carro.')).toBeVisible();
    await pausa(pagina);
    await enviarFotos(pagina, fotos.slice(3), 3);
    await expect(pagina.locator('img[alt^="Foto "]')).toHaveCount(4);
    expect(await semRolagemLateral(pagina), 'retirada sem rolagem lateral em 375 px').toBe(true);
    await auditar(pagina, 'retirada com 4 fotos (375)', registro);
    await pagina.getByRole('heading', { name: /^Fotos/ }).evaluate((titulo) => titulo.scrollIntoView({ block: 'start' }));
    await pausa(pagina, 1500);
    await pagina.screenshot({ path: print('04-vistoria') });
    await pagina.getByRole('button', { name: 'Concluir retirada' }).click();
    await pagina.waitForURL(`**/locacoes/${reserva}/contrato`, { timeout: 90_000 });
    await expect(pagina.getByRole('heading', { name: 'Contrato de locação de veículo' })).toBeVisible();
    expect(await semRolagemLateral(pagina), 'contrato sem rolagem lateral em 375 px').toBe(true);
    await pausa(pagina);
    await trecho.fechar();

    // Critério 13: o arquivo guardado perdeu o EXIF, ficou em pé, menor e fora da pasta pública.
    const guardadas = sistema.consultar("select p.id, p.path from inspection_photos p join inspections i on i.id = p.inspection_id where i.rental_id = ? and i.kind = 'pickup' order by p.id", reserva);
    expect(guardadas).toHaveLength(4);

    for (const [indice, guardada] of guardadas.entries()) {
        const caminho = join(sistema.storage, 'app/private', guardada.path);
        const [largura, altura] = JSON.parse(execFileSync('php', ['-r', 'echo json_encode(array_slice(getimagesize($argv[1]), 0, 2));', caminho]).toString());
        expect(readFileSync(caminho).includes('Exif')).toBe(false);
        expect([largura, altura]).toEqual(indice === 0 ? [1200, 1600] : [1600, 1200]);
        console.log(`foto guardada ${indice + 1}: ${largura}x${altura}, ${statSync(caminho).size} bytes, sem EXIF`);
    }

    expect(readFileSync(fotos[0].caminho).includes('Exif')).toBe(true);

    // 7. Contrato em A4.
    trecho = await gravar(DESKTOP);
    pagina = trecho.pagina;
    await pagina.goto(`/locacoes/${reserva}/contrato`);
    await auditar(pagina, 'contrato', registro);
    await expect(pagina.getByRole('heading', { name: 'Privacidade' })).toBeVisible();
    await pausa(pagina, 1500);
    await pagina.screenshot({ path: print('05-contrato') });
    mkdirSync('test-results', { recursive: true });
    const pdf = await pagina.pdf({ path: 'test-results/contrato.pdf', format: 'A4', printBackground: true, preferCSSPageSize: true });
    const paginas = (pdf.toString('latin1').match(/\/Type\s*\/Page\b/g) ?? []).length;
    const [, larguraPdf, alturaPdf] = pdf.toString('latin1').match(/\/MediaBox\s*\[\s*0 0 ([\d.]+) ([\d.]+)/);
    expect(Math.round(Number(larguraPdf))).toBeGreaterThanOrEqual(594);
    expect(Math.round(Number(larguraPdf))).toBeLessThanOrEqual(596);
    expect(Math.round(Number(alturaPdf))).toBeGreaterThanOrEqual(841);
    expect(Math.round(Number(alturaPdf))).toBeLessThanOrEqual(843);
    console.log(`contrato.pdf: ${pdf.length} bytes, ${paginas} página(s), ${larguraPdf} x ${alturaPdf} pt`);

    // Com as 4 fotos o contrato passa de uma folha: todas levam rubrica e número, e o site não promete uma só.
    const rodape = await pagina.evaluate(() => [...document.styleSheets].flatMap((folha) => [...folha.cssRules]).find((regra) => regra.selectorText === 'contract')?.cssText ?? '');
    expect(rodape).toContain('Rubricas');
    expect(rodape).toContain('counter(pages)');
    expect(readFileSync('site/index.html', 'utf8')).not.toContain('Uma página para imprimir');

    await pagina.mouse.wheel(0, 700);
    await pausa(pagina);
    await pagina.mouse.wheel(0, 900);
    await pausa(pagina);
    const contratoCombinado = await pagina.locator('main, body').first().innerText();

    // Critério 18: multa de infração durante o atraso, com o carro ainda na rua.
    const lancarMulta = async (placa, quando, auto) => {
        await pagina.goto('/multas');
        await pagina.getByRole('button', { name: 'Lançar multa' }).first().click();
        const dialogo = pagina.getByRole('dialog');
        await dialogo.getByLabel('Placa').fill(placa);
        await dialogo.getByLabel('Data e hora da infração').fill(quando);
        await dialogo.getByLabel('Auto de infração').fill(auto);
        await dialogo.getByLabel('Vencimento').fill(campoData(30).slice(0, 10));
        await dialogo.getByLabel('Descrição da infração').fill('Estacionar em local proibido');
        await dialogo.getByLabel('Valor da multa (R$)').fill('195,23');
        await dialogo.getByLabel('Taxa administrativa (R$)').fill('25,00');
        await pausa(pagina);
        await dialogo.getByRole('button', { name: 'Lançar multa' }).click();
        await expect(dialogo).toBeHidden();
    };
    const linhaDaMulta = (auto) => pagina.getByRole('row').filter({ hasText: auto });

    await lancarMulta(placaAtrasada, `${campoData(-1).slice(0, 10)}T23:00`, 'E2E0000001');
    await expect(linhaDaMulta('E2E0000001')).toContainText(`Locação nº ${locacaoAtrasada}`);
    console.log(`multa durante o atraso: ligada à locação nº ${locacaoAtrasada}`);
    await trecho.fechar();

    // 8. Devolução no celular, com hora extra e avaria.
    const antiga = sistema.consultar("select r.id, r.vehicle_id, v.plate, v.odometer_km from rentals r join vehicles v on v.id = r.vehicle_id where v.model = 'Onix Plus' and r.status = 'open'")[0];
    trecho = await gravar(CELULAR);
    pagina = trecho.pagina;
    await pagina.goto(`/locacoes/${antiga.id}/devolucao`);
    await auditar(pagina, 'devolução vazia (375)', registro);
    await pausa(pagina);
    await preencherVistoria(pagina, { km: antiga.odometer_km + 520, combustivel: 5 });
    await enviarFotos(pagina, fotos);
    await pagina.getByRole('button', { name: 'Lançar avaria' }).click();
    await pagina.getByLabel('Avaria 1').fill('Para-choque dianteiro riscado');
    await pagina.getByLabel('Valor (R$)').fill('150,00');
    await pagina.getByLabel('Valor (R$)').blur();
    const fechamento = pagina.locator('section[aria-labelledby="titulo-fechamento"]');
    await expect(fechamento).toContainText('Horas extras');
    await expect(fechamento).toContainText('Para-choque dianteiro riscado');
    await fechamento.scrollIntoViewIfNeeded();
    expect(await semRolagemLateral(pagina), 'devolução sem rolagem lateral em 375 px').toBe(true);
    await auditar(pagina, 'devolução preenchida (375)', registro);
    await pausa(pagina, 2000);
    await pagina.getByRole('button', { name: 'Concluir devolução' }).click();
    await expect(pagina.getByText('Carro devolvido.')).toBeVisible({ timeout: 90_000 });
    const linhas = sistema.consultar('select kind, quantity, unit_cents, total_cents from rental_charges where rental_id = ? order by id', antiga.id);
    const fechada = sistema.consultar('select status, total_cents, ends_at, contracted_ends_at from rentals where id = ?', antiga.id)[0];
    console.log(`fechamento da locação nº ${antiga.id}: ${JSON.stringify(linhas)} total ${fechada.total_cents}`);
    // Sedã: 2 diárias de R$ 180,00, 3 horas extras de 1/6, 220 km além de 300, 3 oitavos de R$ 45,00 e a avaria.
    expect(linhas.map((linha) => linha.total_cents)).toEqual([36_000, 9_000, 26_400, 13_500, 15_000]);
    expect(fechada.total_cents).toBe(99_900);
    expect(fechada.status).toBe('closed');
    expect(fechada.ends_at < fechada.contracted_ends_at).toBe(true);
    expect(sistema.consultar('select odometer_km from vehicles where id = ?', antiga.vehicle_id)[0].odometer_km).toBe(antiga.odometer_km + 520);
    await expect(pagina.getByText('R$ 999,00').first()).toBeVisible();
    expect(await semRolagemLateral(pagina), 'ficha encerrada sem rolagem lateral em 375 px').toBe(true);
    await auditar(pagina, 'ficha encerrada (375)', registro);
    await pagina.getByText('R$ 999,00').first().scrollIntoViewIfNeeded();
    await pausa(pagina, 2000);
    await trecho.fechar();

    // 9. Carro atrasado: não sai de novo sem voltar, e a devolução resolve a reserva que ele alcançou.
    trecho = await gravar(DESKTOP);
    pagina = trecho.pagina;
    const seguinte = sistema.consultar("select r.id from rentals r join vehicles v on v.id = r.vehicle_id where v.plate = ? and r.status = 'reserved'", placaAtrasada)[0].id;
    await pagina.goto(`/locacoes/${seguinte}/retirada`);
    const recusaDeRetirada = pagina.locator('.notice-danger').first();
    await expect(recusaDeRetirada).toBeVisible();
    console.log(`retirada de carro na rua: ${await recusaDeRetirada.innerText()}`);
    await auditar(pagina, 'retirada recusada', registro);
    await pausa(pagina, 1800);

    await pagina.goto(`/locacoes/${locacaoAtrasada}/devolucao`);
    await expect(pagina.getByRole('heading', { name: 'O atraso alcançou outras ocupações do carro' })).toBeVisible();
    const kmAtrasado = sistema.consultar("select odometer_km from inspections where rental_id = ? and kind = 'pickup'", locacaoAtrasada)[0].odometer_km;
    await preencherVistoria(pagina, { km: kmAtrasado + 640, combustivel: 6 });
    await enviarFotos(pagina, fotos);
    await pagina.getByRole('button', { name: 'Concluir devolução' }).click();
    await expect(pagina.getByText(`Escolha o que fazer com a reserva nº ${seguinte}.`)).toBeVisible();
    expect(sistema.consultar('select status from rentals where id = ?', locacaoAtrasada)[0].status).toBe('open');
    const decisao = pagina.getByLabel(`O que fazer com a reserva nº ${seguinte}`);
    const opcoes = await decisao.locator('option').evaluateAll((todas) => todas.map((opcao) => [opcao.value, opcao.textContent.trim()]));
    const [valor, texto] = opcoes.find(([v]) => v.startsWith('swap-')) ?? opcoes.find(([v]) => v === 'cancel');
    await decisao.selectOption(valor);
    console.log(`devolução atrasada: reserva nº ${seguinte} -> ${texto}`);
    await expect(pagina.locator('section[aria-labelledby="titulo-fechamento"]')).toContainText('Diárias');
    await auditar(pagina, 'devolução atrasada', registro);
    await pagina.evaluate(() => window.scrollTo(0, 0));
    await pausa(pagina, 2000);
    await pagina.screenshot({ path: print('06-devolucao') });
    await pagina.getByRole('button', { name: 'Concluir devolução' }).click();
    await expect(pagina.getByText('Carro devolvido.')).toBeVisible({ timeout: 90_000 });
    await pausa(pagina, 1500);

    // O contrato reaberto mantém o período combinado.
    const combinado = sistema.consultar("select strftime('%d/%m/%Y %H:%M', contracted_ends_at) fim from rentals where id = ?", locacaoAtrasada)[0].fim;
    await pagina.goto(`/locacoes/${locacaoAtrasada}/contrato`);
    await expect(pagina.getByText(combinado).first()).toBeVisible();

    // 10. Multas: uma ligada ao contrato e uma sem locação.
    await lancarMulta(antiga.plate, campoData(-1), 'E2E0000002');
    await expect(linhaDaMulta('E2E0000002')).toContainText(`Locação nº ${antiga.id}`);
    await lancarMulta(antiga.plate, campoData(-10), 'E2E0000003');
    await expect(linhaDaMulta('E2E0000003')).toContainText('Sem locação no momento');
    await auditar(pagina, 'multas', registro);
    await pausa(pagina, 2000);
    await pagina.screenshot({ path: print('07-multas') });

    // 11. Clientes com CPF mascarado; abrir a ficha fica registrado.
    await pagina.getByRole('button', { name: 'Cadastros' }).click();
    await pagina.getByRole('link', { name: 'Clientes', exact: true }).click();
    await expect(pagina.getByRole('heading', { name: 'Clientes', level: 1 })).toBeVisible();
    const tabela = await pagina.getByRole('table').innerText();
    expect(tabela).toMatch(/\*\*\*\.\d{3}\.\d{3}-\*\*/);
    expect(tabela).not.toMatch(/\d{3}\.\d{3}\.\d{3}-\d{2}/);
    await auditar(pagina, 'clientes', registro);
    await pausa(pagina, 2000);
    await pagina.screenshot({ path: print('08-clientes') });
    await pagina.getByRole('link', { name: 'Abrir ficha' }).first().click();
    await expect(pagina.getByText('Esta abertura ficou registrada.')).toBeVisible();
    await auditar(pagina, 'ficha do cliente', registro);
    await pausa(pagina);
    await pagina.locator('.counter .brand').click();
    await pausa(pagina, 2000);
    await trecho.fechar();

    // Vídeo: os trechos em um MP4 só, com o celular centralizado.
    const filtros = trechos.map(({ recorte }, i) => `[${i}:v]${recorte}scale=1280:800:force_original_aspect_ratio=decrease,pad=1280:800:(ow-iw)/2:(oh-ih)/2:color=0x1f2933,fps=25,setsar=1[v${i}]`);
    const uniao = `${trechos.map((_, i) => `[v${i}]`).join('')}concat=n=${trechos.length}:v=1:a=0[v]`;
    execFileSync('ffmpeg', ['-y', '-loglevel', 'error', ...trechos.flatMap(({ arquivo }) => ['-i', arquivo]), '-filter_complex', [...filtros, uniao].join(';'), '-map', '[v]', '-c:v', 'libx264', '-preset', 'slow', '-crf', '28', '-pix_fmt', 'yuv420p', '-movflags', '+faststart', 'site/midia/roteiro.mp4']);
    console.log(`site/midia/roteiro.mp4: ${statSync('site/midia/roteiro.mp4').size} bytes`);
    expect(contratoCombinado).toContain('Devolução combinada');

    console.log(`requisições no roteiro: ${registro.pedidos.length}, externas: ${registro.externos.length}; telas no axe: ${registro.axe.length}`);
    expect(registro.externos).toEqual([]);
    expect(registro.errosDePagina).toEqual([]);
    expect(graves(registro)).toEqual([]);
});
