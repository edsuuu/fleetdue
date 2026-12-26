/*
 * Toda tela do sistema e da página de site/, em cada estado, nos três motores: 320 a 1920 px, tema claro
 * e escuro, com e sem prefers-reduced-motion. Reprova rolagem lateral, texto cortado, partido ou
 * sobreposto, alvo menor que 44 px no toque e 24 px com mouse, controle inalcançável, imagem quebrada, erro no console, pedido para
 * fora e contraste abaixo de AA. O último caso quebra a página de propósito e confere que a medida reprova.
 *
 * Uso: npx playwright test telas            E2E_PRINTS=pasta guarda as imagens (só no Chromium)
 *      E2E_PUBLICADA=1 npx playwright test telas -g site    confere a página que está no ar
 */
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import AxeBuilder from '@axe-core/playwright';
import { test as base, expect } from '@playwright/test';
import { PORTA, campoData, entrar, subirSistema } from './apoio.js';

const APARELHOS = [
    { nome: 'toque', toque: true, medidas: [[320, 568], [375, 667], [768, 1024]] },
    { nome: 'mesa', toque: false, medidas: [[1024, 768], [1280, 800], [1440, 900], [1920, 1080]] },
];
const COM_AXE = [375, 1440];
const COM_PRINT = [320, 375, 768, 1024, 1280, 1440, 1920];
const SITE = 'https://edsuuu.github.io/fleetdue/';
const LONGO = 'Transitar em velocidade superior à máxima permitida, medida por equipamento';

const test = base.extend({
    cheio: [async ({}, usar) => {
        const sistema = await subirSistema({ dados: 'telas' });
        await usar(sistema);
        await sistema.derrubar();
    }, { scope: 'worker' }],
    vazio: [async ({}, usar) => {
        const sistema = await subirSistema({ dados: 'vazio', porta: PORTA + 4 });
        await usar(sistema);
        await sistema.derrubar();
    }, { scope: 'worker' }],
    // Uma entrada por servidor; as telas reaproveitam a sessão.
    sessoes: [async ({}, usar) => usar(new Map()), { scope: 'worker' }],
});

test.describe.configure({ mode: 'parallel' });

/** Roda dentro da página. A linha do tempo pode rolar de lado por dentro; mais nada pode. Devolve a lista de problemas; vazia quando está tudo certo. */
async function medir({ alvoMinimo } = { alvoMinimo: 24 }) {
    const problemas = new Set();
    const largura = document.documentElement.clientWidth;
    const texto = (elemento) => (elemento.getAttribute('aria-label') || elemento.textContent || elemento.value || elemento.type || '').trim().replace(/\s+/g, ' ').slice(0, 40);
    const nome = (elemento) => `${elemento.tagName.toLowerCase()}${elemento.classList.length ? `.${elemento.classList[0]}` : ''} "${texto(elemento)}"`;
    const visivel = (elemento) => elemento.checkVisibility({ opacityProperty: true, visibilityProperty: true });
    const px = (numero) => Math.round(numero);
    const cruza = (a, b) => Math.min(a.right, b.right) - Math.max(a.left, b.left) > 2 && Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top) > 2;
    const modal = document.querySelector('dialog[open]');
    // O que flutua por cima de propósito só é comparado com o que está na mesma camada.
    const camadas = new Map();
    const camada = (elemento) => {
        if (!elemento) {
            return null;
        }

        if (!camadas.has(elemento)) {
            camadas.set(elemento, elemento.matches('dialog, .menu-panel') || getComputedStyle(elemento).position === 'fixed' ? elemento : camada(elemento.parentElement));
        }

        return camadas.get(elemento);
    };

    // Antes das medidas: imagem que ainda não chegou muda a altura da página.
    for (const imagem of document.images) {
        imagem.loading = 'eager';

        if (!imagem.complete) {
            await new Promise((pronto) => { imagem.onload = pronto; imagem.addEventListener('error', pronto); });
        }

        if (imagem.naturalWidth === 0) {
            problemas.add(`imagem quebrada: ${imagem.getAttribute('src')}`);
        }
    }

    const linhasDoTempo = [...document.querySelectorAll('.timeline[role=region]')];
    const voltarAoComeco = () => {
        window.scrollTo(0, 0);
        linhasDoTempo.forEach((linha) => { linha.scrollLeft = 0; });
    };
    voltarAoComeco();

    if (document.documentElement.scrollWidth > largura) {
        problemas.add(`rolagem lateral: ${document.documentElement.scrollWidth} px em ${largura}`);
    }

    // Texto: dentro da tela, inteiro dentro de quem o corta, palavra sem partir.
    const textos = [];
    const caminhante = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);

    while (caminhante.nextNode()) {
        const no = caminhante.currentNode;
        const pai = no.parentElement;

        if (no.data.trim() === '' || pai.closest('script, style, noscript, option, datalist, textarea, svg, video') || !visivel(pai)) {
            continue;
        }

        const faixa = document.createRange();
        faixa.selectNodeContents(no);
        const linhas = [...faixa.getClientRects()].filter((r) => r.width > 0 && r.height > 0);

        // Fora da tela por cima (atalho "Pular para o conteúdo") ou reduzido a 1 px (só para leitor de tela).
        if (linhas.length === 0 || linhas.every((r) => r.bottom <= 0)) {
            continue;
        }

        const cortes = [];
        let escondido = false;

        for (let dono = pai; dono && dono !== document.body; dono = dono.parentElement) {
            const estilo = getComputedStyle(dono);
            const caixa = dono.getBoundingClientRect();

            if (estilo.overflowX !== 'visible' || estilo.overflowY !== 'visible') {
                escondido ||= caixa.width <= 2 || caixa.height <= 2;
                cortes.push({ dono, caixa, estilo });
            }

            if (estilo.position === 'fixed' || dono === modal) {
                break;
            }
        }

        if (escondido) {
            continue;
        }

        // Com reticências, o texto acaba onde a caixa acaba.
        const fim = Math.min(...cortes.filter(({ estilo }) => estilo.textOverflow === 'ellipsis').map(({ caixa }) => caixa.right));

        for (const r of linhas) {
            // A caixa da linha é mais alta que a letra: um quinto em cima e embaixo não conta.
            const miolo = { left: r.left, right: Math.min(r.right, fim), top: r.top + r.height * 0.2, bottom: r.bottom - r.height * 0.2 };
            const trecho = `"${no.data.trim().replace(/\s+/g, ' ').slice(0, 40)}" em ${nome(pai).split(' ')[0]}`;
            let rolado = false;
            let rolaDeLado = false;

            // O nome que não coube na barra da agenda desce para uma linha que não aparece.
            const cortado = pai.closest('.timeline-who') && cortes.some(({ caixa }) => miolo.top >= caixa.bottom - 2);

            for (const { dono, caixa, estilo } of cortes) {
                const rola = (eixo) => ['auto', 'scroll'].includes(eixo);

                rolaDeLado ||= linhasDoTempo.includes(dono) && dono.scrollWidth > dono.clientWidth;

                if (!cortado && !rolaDeLado && (r.left < caixa.left - 1 || miolo.right > caixa.right + 1)) {
                    problemas.add(`texto cortado na largura: ${trecho}`);
                }

                if (rola(estilo.overflowY) && dono.scrollHeight > dono.clientHeight) {
                    rolado = true;
                    break;
                }

                // Exceção: o nome do cliente só entra na barra da agenda em que cabe inteiro. Ele está no
                // rótulo, no título e na tabela "Ver em tabela".
                if (!pai.closest('.timeline-who') && (miolo.top < caixa.top || miolo.bottom > caixa.bottom)) {
                    problemas.add(`texto cortado na altura: ${trecho}`);
                }
            }

            if (!cortado && !rolaDeLado && (r.left < -1 || miolo.right > largura + 1)) {
                problemas.add(`texto fora da tela: ${trecho}, ${px(r.left)} a ${px(r.right)}`);
            }

            if (!cortado) {
                textos.push({ no, pai, ...miolo, trecho, camada: camada(pai), rolado });
            }
        }

        if (linhas.length > 1) {
            for (const { 0: palavra, index } of no.data.matchAll(/\S+/g)) {
                // Exceção: e-mail, endereço e palavra com mais de 20 letras não têm onde quebrar, e palavra
                // comum pode quebrar no hífen. Marca e modelo de carro, não.
                const carro = /^(T-Cross|Mercedes-Benz)/.test(palavra);

                if (palavra.length > 20 || (!carro && /[@/\\:-]/.test(palavra))) {
                    continue;
                }

                faixa.setStart(no, index);
                faixa.setEnd(no, index + palavra.length);

                if (new Set([...faixa.getClientRects()].filter((r) => r.width > 0).map((r) => px(r.top))).size > 1) {
                    problemas.add(`palavra partida: "${palavra}" em ${nome(pai)}`);
                }
            }
        }
    }

    // Dica do campo e número ou dinheiro digitado: não aparecem nas medidas de texto. Nome e e-mail longos rolam no campo.
    const lapis = document.createElement('canvas').getContext('2d');

    for (const campo of document.querySelectorAll('input[placeholder], input[type=number], input[inputmode=decimal]')) {
        const estilo = getComputedStyle(campo);
        const conteudo = campo.type === 'number' || campo.inputMode === 'decimal' ? campo.value || campo.placeholder : campo.placeholder;
        lapis.font = estilo.font || `${estilo.fontWeight} ${estilo.fontSize} ${estilo.fontFamily}`;

        if (visivel(campo) && lapis.measureText(conteudo).width > campo.offsetWidth - 2 - parseFloat(estilo.paddingLeft) - parseFloat(estilo.paddingRight) + 1) {
            problemas.add(`campo cortado: "${conteudo}"`);
        }
    }

    // Sobreposição: texto com texto, texto com caixa e caixa com caixa.
    const caixas = [...document.querySelectorAll('img, video, svg, button, .btn, input:not([type=hidden]), select, textarea, summary, .plate, .status, .timeline-bar, .avatar')]
        .filter(visivel)
        .map((elemento) => ({ elemento, camada: camada(elemento), ...elemento.getBoundingClientRect().toJSON() }))
        .filter((c) => c.width > 2 && c.bottom > 0);

    for (const [indice, a] of textos.entries()) {
        for (const b of textos.slice(indice + 1)) {
            if (a.no !== b.no && a.camada === b.camada && cruza(a, b)) {
                problemas.add(`textos sobrepostos: ${a.trecho} e ${b.trecho}`);
            }
        }

        for (const c of caixas) {
            if (a.camada === c.camada && !c.elemento.contains(a.pai) && cruza(a, c)) {
                problemas.add(`texto sob outra peça: ${a.trecho} e ${nome(c.elemento)}`);
            }
        }
    }

    for (const [indice, a] of caixas.entries()) {
        for (const b of caixas.slice(indice + 1)) {
            // Exceção: o olho da senha fica dentro do campo, que reserva o espaço dele.
            const olho = b.elemento.closest('.control-wrap')?.contains(a.elemento);

            if (a.camada === b.camada && !olho && !a.elemento.contains(b.elemento) && !b.elemento.contains(a.elemento) && cruza(a, b)) {
                problemas.add(`peças sobrepostas: ${nome(a.elemento)} e ${nome(b.elemento)}`);
            }
        }
    }

    // Alvo de toque, e se dá para chegar nele: com diálogo, menu ou aviso aberto, só o que está dentro conta,
    // porque o resto fica embaixo até a pessoa fechar. O fundo é medido no caso da mesma tela sem nada aberto.
    const escopo = ['dialog[open]', '.menu-panel', '.toast'].map((seletor) => document.querySelector(seletor)).find((elemento) => elemento && visivel(elemento)) ?? document;

    if (escopo !== document) {
        // O menu rola por dentro em tela baixa: vale o que aparece depois de rolar até ele.
        escopo.scrollIntoView({ block: 'nearest', behavior: 'instant' });
        const { left, right, top, bottom } = escopo.getBoundingClientRect();

        if (left < 0 || top < 0 || right > innerWidth + 1 || bottom > innerHeight + 1) {
            problemas.add(`${nome(escopo)} passa da tela`);
        }
    }

    for (const alvo of escopo.querySelectorAll('a[href], button, input:not([type=hidden]), select, textarea, summary')) {
        if (alvo.disabled || !alvo.checkVisibility({ visibilityProperty: true }) || alvo.matches('.skip')) {
            continue;
        }

        const { width, height } = (alvo.matches('[type=checkbox], [type=radio]') && alvo.closest('label') || alvo).getBoundingClientRect();
        // Exceções da WCAG 2.5.8: link no meio de uma frase, e barra da agenda, que tem a mesma ação em
        // "Ver em tabela" e cuja largura é a duração da locação.
        const naFrase = getComputedStyle(alvo).display === 'inline' && alvo.parentElement.textContent.trim().length > alvo.textContent.trim().length;
        const barra = alvo.matches('.timeline-bar');

        if (!naFrase && !barra && (width < alvoMinimo - 0.5 || height < alvoMinimo - 0.5)) {
            problemas.add(`alvo pequeno: ${nome(alvo)}, ${px(width)} x ${px(height)}`);
        }

        alvo.scrollIntoView({ block: 'center', inline: 'nearest', behavior: 'instant' });
        const [r] = alvo.getClientRects();
        const achado = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);

        if (!barra && !(achado && (alvo.contains(achado) || achado.contains(alvo) || achado.closest('label')?.contains(alvo)))) {
            problemas.add(`controle inalcançável: ${nome(alvo)}${achado ? `, coberto por ${nome(achado)}` : ''}`);
        }
    }

    if (matchMedia('(prefers-reduced-motion: reduce)').matches) {
        // Só o que está na tela: em diálogo fechado o WebKit devolve o estilo de antes da troca de preferência.
        for (const elemento of [...document.querySelectorAll('*')].filter((e) => e.checkVisibility())) {
            for (const pseudo of [null, '::before', '::after']) {
                const estilo = getComputedStyle(elemento, pseudo);

                if (`${estilo.animationDuration},${estilo.transitionDuration}`.split(',').some((duracao) => parseFloat(duracao) > 0.01)) {
                    problemas.add(`movimento com reduce: ${nome(elemento)}`);
                }
            }
        }
    }

    voltarAoComeco();
    modal?.scrollTo(0, 0);

    return [...problemas];
}

const assentar = (pagina) => pagina.evaluate(async () => {
    await document.fonts.ready;
    await new Promise((pronto) => requestAnimationFrame(() => requestAnimationFrame(pronto)));
    await Promise.all(document.getAnimations().filter((a) => a.effect.getComputedTiming().endTime !== Infinity).map((a) => a.finished.catch(() => {})));
});

/** Responde o endereço da página publicada com os arquivos de site/. */
const servirPagina = (contexto) => contexto.route(`${SITE}**`, (pedido) => {
    const arquivo = join('site', new URL(pedido.request().url()).pathname.replace('/fleetdue/', '') || 'index.html');
    const trecho = pedido.request().headers().range?.match(/^bytes=(\d+)-(\d*)$/);

    if (!existsSync(arquivo)) {
        return pedido.fulfill({ status: 404 });
    }

    if (!trecho) {
        return pedido.fulfill({ path: arquivo });
    }

    // O navegador pede o vídeo em pedaços, como o GitHub Pages responde.
    const bytes = readFileSync(arquivo);
    const fim = trecho[2] === '' ? bytes.length - 1 : Number(trecho[2]);

    return pedido.fulfill({ status: 206, contentType: 'video/mp4', headers: { 'accept-ranges': 'bytes', 'content-range': `bytes ${trecho[1]}-${fim}/${bytes.length}` }, body: bytes.subarray(Number(trecho[1]), fim + 1) });
});

/** Abre a tela uma vez por tipo de aparelho e mede em todas as larguras, temas e preferências de movimento. */
async function conferir({ browser, browserName, sistema, sessoes }, { nome, rota, conta = 'gerente@example.com', preparar, semScript = false, recarregar = false, status = 200 }) {
    const problemas = new Map();
    const chave = `${sistema?.url} ${conta}`;

    for (const { nome: aparelho, toque, medidas } of APARELHOS) {
        const contexto = await browser.newContext({ baseURL: sistema?.url, viewport: { width: medidas[0][0], height: medidas[0][1] }, hasTouch: toque, storageState: conta ? sessoes.get(chave) : undefined });
        const pagina = await contexto.newPage();
        const anotar = (onde, itens) => itens.forEach((item) => problemas.set(item, [...(problemas.get(item) ?? []), onde]));
        pagina.setDefaultTimeout(20_000);

        if (sistema && conta && !sessoes.has(chave)) {
            await entrar(pagina, conta);
            sessoes.set(chave, await contexto.storageState());
        }

        if (!sistema && !process.env.E2E_PUBLICADA) {
            await servirPagina(contexto);
        }

        if (semScript) {
            // Com o JavaScript desligado no navegador a própria medida não roda: a página é que fica sem o dela.
            await contexto.route(/\.js(\?|$)/, (pedido) => pedido.fulfill({ contentType: 'text/javascript', body: '' }));
        }

        let ouvindo = true;
        pagina.on('console', (mensagem) => ouvindo && mensagem.type() === 'error' && !(status !== 200 && mensagem.text().includes(status)) && anotar(aparelho, [`console: ${mensagem.text()}`]));
        pagina.on('pageerror', (erro) => anotar(aparelho, [`erro de script: ${erro.message}`]));
        pagina.on('response', (resposta) => resposta.status() >= 400 && resposta.status() !== status && anotar(aparelho, [`${resposta.status()} em ${resposta.url()}`]));

        pagina.on('request', (pedido) => /^https?:/.test(pedido.url()) && !pedido.url().startsWith(sistema?.url ?? SITE) && anotar(aparelho, [`pedido para fora: ${pedido.url()}`]));

        const abrir = async () => {
            const endereco = sistema ? (typeof rota === 'function' ? rota(sistema) : rota) : SITE + rota;
            expect((await pagina.goto(endereco)).status(), endereco).toBe(status);
            await pagina.waitForLoadState('networkidle');
            await preparar?.(pagina, { sistema, toque, calar: () => { ouvindo = false; } });
            await pagina.waitForLoadState('networkidle');
        };

        for (const reducedMotion of ['no-preference', 'reduce']) {
            await pagina.emulateMedia({ reducedMotion });

            // Só a página do projeto lê a preferência por script, na abertura; no sistema é tudo CSS.
            if (reducedMotion === 'no-preference' || recarregar) {
                await abrir();
            }

            for (const [width, height] of medidas) {
                await pagina.setViewportSize({ width, height });

                for (const colorScheme of ['light', 'dark']) {
                    await pagina.emulateMedia({ colorScheme, reducedMotion });
                    await assentar(pagina);
                    const onde = `${width} ${colorScheme}${reducedMotion === 'reduce' ? ' reduce' : ''}`;
                    anotar(onde, await pagina.evaluate(medir, { alvoMinimo: toque ? 44 : 24 }));

                    if (reducedMotion === 'reduce') {
                        continue;
                    }

                    if (COM_AXE.includes(width)) {
                        const { violations } = await new AxeBuilder({ page: pagina }).analyze();
                        anotar(onde, violations.map((v) => `axe ${v.id}: ${v.nodes.slice(0, 3).map((n) => n.target.join(' ')).join(' | ')}`));
                    }

                    if (process.env.E2E_PRINTS && browserName === 'chromium' && COM_PRINT.includes(width)) {
                        const aberto = await pagina.locator('dialog[open]').count();
                        const foto = (sufixo, fullPage) => pagina.screenshot({ path: join(process.env.E2E_PRINTS, `${nome}${sufixo}-${width}-${colorScheme === 'light' ? 'claro' : 'escuro'}.jpg`), type: 'jpeg', quality: 80, fullPage });
                        await foto('', aberto === 0);

                        // A primeira dobra, para comparar o painel com os outros projetos.
                        if (nome === 'hoje' && [375, 1440].includes(width) && colorScheme === 'light') {
                            await foto('-dobra', false);
                        }
                    }
                }
            }
        }

        await contexto.close();
    }

    expect([...problemas].map(([item, onde]) => `${item} [${onde.join(', ')}]`)).toEqual([]);
}

const locacao = (condicao, sufixo = '') => ({ consultar }) => `/locacoes/${consultar(`select r.id from rentals r join customers c on c.id = r.customer_id where ${condicao} order by r.id desc`)[0].id}${sufixo}`;
const COM_FOTOS = "r.status = 'open' and c.name like 'Maria Aparecida dos Santos%'";
const RESERVADA = "r.status = 'reserved' and c.name like 'Maria Aparecida dos Santos%'";
const ATRASADA = "r.status = 'open' and r.ends_at <= datetime('now', 'localtime')";
const clicar = (nome) => (pagina) => pagina.getByRole('button', { name: nome }).first().click();
const abrirDialogo = (botao, gravar) => async (pagina) => {
    await clicar(botao)(pagina);
    await expect(pagina.getByRole('dialog')).toBeVisible();

    if (gravar) {
        await pagina.getByRole('dialog').getByRole('button', { name: gravar, exact: true }).click();
        await expect(pagina.getByRole('dialog').locator('.field-error').first()).toBeVisible();
    }
};
const buscarCarro = (dias, categoria) => async (pagina) => {
    await pagina.getByLabel('Início').fill(campoData(dias));
    await pagina.getByLabel('Fim', { exact: true }).fill(campoData(dias + 1));

    if (categoria) {
        await pagina.getByLabel('Categoria').selectOption({ label: categoria });
    }

    await clicar('Buscar')(pagina);
    await expect(pagina.locator('[aria-live=polite] strong').first()).toBeVisible();
};
const enviarFotos = async (pagina) => {
    for (const [indice, arquivo] of ['01-hoje', '02-disponibilidade', '03-reserva', '04-vistoria'].entries()) {
        await pagina.getByLabel('Tirar ou escolher uma foto').setInputFiles(`site/midia/${arquivo}.png`);
        await expect(pagina.getByAltText(`Foto ${indice + 1} da vistoria`)).toBeVisible();
    }
};
const confirmarSenha = async (pagina) => {
    if (pagina.url().includes('confirm-password')) {
        await pagina.getByLabel(/senha/i).first().fill('demonstracao');
        await pagina.locator('form button[type=submit]').first().click();
        await pagina.waitForURL('**/settings/security');
        // Antes de o Livewire ligar os botões, o clique se perde.
        await pagina.waitForLoadState('networkidle');
    }
};

/** Abre o diálogo da verificação e vai até "Confirme o código". Devolve a chave do aplicativo autenticador. */
const pedirCodigo = async (pagina) => {
    const dialogo = pagina.getByRole('dialog');
    await clicar('Ligar verificação')(pagina);
    const chave = await dialogo.getByLabel('Ou digite a chave no aplicativo').inputValue();
    await dialogo.getByRole('button', { name: 'Continuar' }).click();
    await expect(dialogo.getByRole('heading', { name: 'Confirme o código' })).toBeVisible();

    return chave;
};

const TELAS = [
    { nome: 'login', rota: '/login', conta: null },
    {
        nome: 'login-erro', rota: '/login', conta: null, async preparar(pagina) {
            await pagina.getByLabel(/e-?mail/i).fill(`ninguem-${Date.now()}@example.com`);
            await pagina.getByLabel(/senha/i).first().fill('errada');
            await clicar('Entrar')(pagina);
            await expect(pagina.locator('.field-error')).toBeVisible();
        },
    },
    { nome: 'esqueci-a-senha', rota: '/forgot-password', conta: null },
    {
        nome: 'redefinir-senha-erro', rota: '/reset-password/token?email=maria.aparecida.albuquerque.vasconcelos@locacoes-corporativas.example.com', conta: null, async preparar(pagina) {
            await pagina.getByLabel('Nova senha', { exact: true }).fill('demonstracao');
            await pagina.getByLabel('Repita a nova senha').fill('diferente');
            await clicar('Redefinir senha')(pagina);
            await expect(pagina.locator('.field-error').first()).toBeVisible();
        },
    },
    ...['codigo', 'recuperacao'].map((passo) => ({
        nome: `duas-etapas-${passo}`, rota: '/login', conta: null, async preparar(pagina) {
            await pagina.getByLabel(/e-?mail/i).fill('duas-etapas@example.com');
            await pagina.getByLabel(/senha/i).first().fill('demonstracao');
            await clicar('Entrar')(pagina);
            await pagina.waitForURL('**/two-factor-challenge');

            if (passo === 'recuperacao') {
                await clicar('Usar um código de recuperação')(pagina);
            }
        },
    })),
    { nome: 'nao-encontrada', rota: '/nada-aqui', status: 404 },
    { nome: 'sem-permissao', rota: '/tarifas', conta: 'atendente@example.com', status: 403 },
    { nome: 'hoje', rota: '/hoje' },
    { nome: 'hoje-em-tabela', rota: '/hoje', preparar: (pagina) => pagina.getByText('Ver em tabela').click() },
    { nome: 'hoje-atrasadas', rota: '/hoje?lista=overdue' },
    { nome: 'hoje-carro', rota: ({ consultar }) => `/hoje?carro=${consultar("select v.id from vehicles v join rentals r on r.vehicle_id = v.id where r.status = 'open' and r.ends_at <= datetime('now', 'localtime')")[0].id}` },
    {
        nome: 'hoje-regua-adiante', rota: '/hoje', async preparar(pagina) {
            await pagina.getByLabel('Ver até').press('PageUp');
            await expect(pagina.locator('.timeline-bar.is-due').first()).toBeVisible();
        },
    },
    {
        nome: 'hoje-sem-script', rota: '/hoje', semScript: true, async preparar(pagina) {
            await expect(pagina.locator('#regua')).toBeHidden();
            await expect(pagina.locator('.timeline-rows > li')).toHaveCount(8);
            await expect(pagina.locator('.timeline-now').first()).toBeAttached();
            await expect(pagina.locator('.agenda-row').first()).toBeVisible();
        },
    },
    {
        nome: 'ficha-com-faixa', rota: '/hoje', async preparar(pagina) {
            const barra = pagina.locator('.timeline-bar.status-open').first();
            const endereco = await barra.getAttribute('href');
            await barra.click();
            await pagina.waitForURL(endereco);
            await expect(pagina.locator('.strip .timeline-rows > li')).toHaveCount(1);
            await expect(pagina.locator('.strip .timeline-bar[aria-current]')).toHaveAttribute('href', endereco);
            await expect(pagina.locator('#regua')).toHaveCount(0);
        },
    },
    {
        nome: 'menu-de-cadastros', rota: '/hoje', async preparar(pagina) {
            await clicar('Cadastros')(pagina);
            await expect(pagina.locator('.menu-panel')).toBeVisible();
        },
    },
    { nome: 'disponibilidade', rota: '/disponibilidade', preparar: buscarCarro(60) },
    {
        nome: 'disponibilidade-nada-livre', rota: '/disponibilidade', async preparar(pagina) {
            // Um SUV está atrasado e o outro entra na oficina daqui a dois dias.
            await buscarCarro(2, 'SUV')(pagina);
            await expect(pagina.getByText('Nenhum carro livre no período')).toBeVisible();
        },
    },
    {
        nome: 'disponibilidade-erro', rota: '/disponibilidade', async preparar(pagina) {
            await pagina.getByLabel('Início').fill(campoData(3));
            await pagina.getByLabel('Fim', { exact: true }).fill(campoData(2));
            await clicar('Buscar')(pagina);
            await expect(pagina.locator('.field-error').first()).toBeVisible();
        },
    },
    {
        nome: 'sem-servidor', rota: '/disponibilidade', async preparar(pagina, { calar }) {
            calar();
            await pagina.route('**/livewire*/update', (pedido) => pedido.abort());
            await clicar('Buscar')(pagina);
            await expect(pagina.locator('.toast')).toBeVisible();
        },
    },
    { nome: 'locacoes', rota: '/locacoes' },
    { nome: 'reserva-nova', rota: '/locacoes/nova' },
    {
        nome: 'reserva-erro', rota: '/locacoes/nova', async preparar(pagina) {
            await pagina.locator('form.card').evaluate((formulario) => { formulario.noValidate = true; });
            await clicar('Reservar')(pagina);
            await expect(pagina.locator('.field-error').first()).toBeVisible();
        },
    },
    { nome: 'ficha-reservada', rota: locacao(RESERVADA) },
    { nome: 'ficha-na-rua', rota: locacao(COM_FOTOS) },
    { nome: 'ficha-atrasada', rota: locacao(ATRASADA) },
    { nome: 'ficha-encerrada', rota: locacao("r.status = 'closed'") },
    { nome: 'ficha-cancelada', rota: locacao("r.status = 'cancelled'") },
    { nome: 'retirada', rota: locacao(RESERVADA, '/retirada'), preparar: enviarFotos },
    {
        nome: 'retirada-erro', rota: locacao(RESERVADA, '/retirada'), async preparar(pagina) {
            await clicar('Concluir retirada')(pagina);
            await expect(pagina.locator('.field-error').first()).toBeVisible();
        },
    },
    { nome: 'retirada-ja-feita', rota: locacao(COM_FOTOS, '/retirada') },
    { nome: 'devolucao-ja-feita', rota: locacao("r.status = 'closed'", '/devolucao') },
    {
        nome: 'devolucao-atrasada', rota: locacao(ATRASADA, '/devolucao'), async preparar(pagina) {
            pagina.on('dialog', (dialogo) => dialogo.accept());
            await pagina.getByLabel('Quilometragem no painel').fill('99999');
            await pagina.getByLabel('Quilometragem no painel').blur();
            await pagina.getByRole('radio', { name: '3', exact: true }).check();
            await clicar('Lançar avaria')(pagina);
            await pagina.getByLabel('Avaria 1', { exact: true }).fill(LONGO);
            await pagina.getByLabel('Valor (R$)').fill('1.234.567,89');
            await pagina.getByLabel('Valor (R$)').blur();
            await expect(pagina.locator('.receipt')).toContainText(LONGO);
            await clicar('Concluir devolução')(pagina);
            await expect(pagina.getByText('Nada foi gravado')).toBeVisible();
        },
    },
    { nome: 'contrato', rota: locacao(COM_FOTOS, '/contrato') },
    { nome: 'clientes', rota: '/clientes' },
    {
        nome: 'clientes-sem-resultado', rota: '/clientes', async preparar(pagina) {
            await pagina.getByLabel('Buscar por nome ou CPF completo').fill('ninguém com este nome');
            await expect(pagina.getByText('Nenhum cliente encontrado')).toBeVisible();
        },
    },
    { nome: 'cliente', rota: ({ consultar }) => `/clientes/${consultar("select id from customers where name like 'Maria Aparecida dos Santos%'")[0].id}` },
    { nome: 'cliente-anonimizado', rota: ({ consultar }) => `/clientes/${consultar('select id from customers where anonymized_at is not null')[0].id}` },
    {
        nome: 'cliente-novo-erro', rota: '/clientes/novo', async preparar(pagina) {
            await clicar('Cadastrar')(pagina);
            await expect(pagina.locator('.field-error').first()).toBeVisible();
        },
    },
    { nome: 'frota', rota: '/frota' },
    { nome: 'frota-novo-erro', rota: '/frota', preparar: abrirDialogo('Novo veículo', 'Gravar veículo') },
    { nome: 'frota-editar', rota: '/frota', preparar: abrirDialogo(/^Editar/) },
    { nome: 'manutencoes', rota: '/manutencoes' },
    {
        nome: 'manutencoes-concluidas', rota: '/manutencoes', async preparar(pagina) {
            await pagina.getByLabel('Mostrar').selectOption('done');
            await expect(pagina.getByRole('columnheader', { name: 'Custo', includeHidden: true })).toHaveCount(1);
        },
    },
    { nome: 'manutencao-nova-erro', rota: '/manutencoes', preparar: abrirDialogo('Agendar manutenção', 'Agendar') },
    { nome: 'manutencao-remarcar', rota: '/manutencoes', preparar: abrirDialogo(/^Remarcar/) },
    { nome: 'manutencao-concluir-erro', rota: '/manutencoes', preparar: abrirDialogo(/^Concluir/, 'Concluir manutenção') },
    { nome: 'multas', rota: '/multas' },
    { nome: 'multa-nova-erro', rota: '/multas', preparar: abrirDialogo('Lançar multa', 'Lançar multa') },
    { nome: 'tarifas', rota: '/tarifas' },
    { nome: 'tarifa-nova-erro', rota: '/tarifas', preparar: abrirDialogo('Nova categoria', 'Gravar categoria') },
    { nome: 'tarifa-editar', rota: '/tarifas', preparar: abrirDialogo(/^Editar/) },
    { nome: 'usuarios', rota: '/usuarios' },
    {
        nome: 'usuarios-erro', rota: '/usuarios', async preparar(pagina) {
            await clicar(/^Redefinir senha de Maria/)(pagina);
            await expect(pagina.getByRole('heading', { name: /^Nova senha de/ })).toBeVisible();
            await clicar('Criar usuário')(pagina);
            await expect(pagina.locator('.field-error').first()).toBeVisible();
        },
    },
    { nome: 'perfil', rota: '/settings/profile' },
    { nome: 'aparencia', rota: '/settings/appearance' },
    { nome: 'confirmar-senha', rota: '/user/confirm-password' },
    { nome: 'seguranca', rota: '/settings/security', preparar: confirmarSenha },
    {
        nome: 'seguranca-duas-etapas', rota: '/settings/security', async preparar(pagina) {
            await confirmarSenha(pagina);
            await clicar('Ligar verificação')(pagina);
            await expect(pagina.getByRole('dialog').locator('.qr svg')).toBeVisible();
        },
    },
    {
        nome: 'seguranca-confirmar-codigo', rota: '/settings/security', async preparar(pagina) {
            await confirmarSenha(pagina);
            await pedirCodigo(pagina);
        },
    },
    {
        // Conta só deste caso: ligada a verificação, a entrada dela passa a pedir o código.
        nome: 'seguranca-codigos-de-recuperacao', rota: '/settings/security', conta: 'verificacao@example.com', async preparar(pagina) {
            await confirmarSenha(pagina);

            // O segundo aparelho encontra a verificação já ligada.
            if (await pagina.getByRole('button', { name: 'Ligar verificação', exact: true }).isVisible()) {
                const chave = await pedirCodigo(pagina);
                await pagina.getByLabel('Código de 6 dígitos').fill(execFileSync('php', ['-r', 'require "vendor/autoload.php"; echo (new PragmaRX\\Google2FA\\Google2FA)->getCurrentOtp($argv[1]);', chave]).toString());
                await clicar('Confirmar')(pagina);
            }

            await expect(pagina.getByRole('button', { name: 'Desligar verificação' })).toBeVisible();
            await clicar('Ver códigos')(pagina);
            await expect(pagina.locator('.codes li').first()).toBeVisible();
            await expect(pagina.getByRole('button', { name: 'Gerar novos' })).toBeVisible();
        },
    },
];

for (const tela of TELAS) {
    test(`tela ${tela.nome}`, async ({ browser, browserName, cheio, sessoes }) => conferir({ browser, browserName, sistema: cheio, sessoes }, tela));
}

for (const area of ['hoje', 'disponibilidade', 'locacoes', 'locacoes/nova', 'clientes', 'frota', 'manutencoes', 'multas', 'tarifas']) {
    test(`sistema vazio: ${area}`, async ({ browser, browserName, vazio, sessoes }) => conferir({ browser, browserName, sistema: vazio, sessoes }, { nome: `vazio-${area.replace('/', '-')}`, rota: `/${area}` }));
}

test('painel: a linha do tempo fica presa sem cobrir o foco, e os dias rolam pelo teclado', async ({ browser, cheio }) => {
    const contexto = await browser.newContext({ baseURL: cheio.url, viewport: { width: 1280, height: 800 } });
    const pagina = await contexto.newPage();
    const topo = () => pagina.locator('.panel-top').evaluate((painel) => painel.getBoundingClientRect().toJSON());
    const carros = pagina.locator('.timeline-rows > li');
    await entrar(pagina);
    await expect(carros).toHaveCount(8);

    // Da segunda página, o contador volta à primeira com só os carros dele.
    // A régua fica onde estava, e as barras novas saem marcadas pela mesma hora.
    const regua = pagina.getByLabel('Ver até');
    await regua.press('PageUp');
    await regua.press('PageUp');
    const hora = await regua.inputValue();
    await pagina.getByRole('button', { name: 'Próxima' }).click();
    await expect(pagina.getByText('Página 2 de')).toBeVisible();
    await expect(pagina.locator('.timeline-bar.is-due').first()).toBeVisible();
    await expect(regua).toHaveValue(hora);
    await expect(regua).toHaveAttribute('aria-valuetext', /\d (sai|saem|volta|voltam) nesta página$/);
    await pagina.locator('.counter-item', { hasText: 'Atrasadas' }).click();
    await expect(carros).toHaveCount(1);
    await expect(pagina.locator('.agenda-list')).toHaveCount(1);

    // Um item só ocupa a largura da lista, em vez de uma coluna estreita num canto da tela.
    const larguras = await pagina.locator('.agenda-list, .agenda-list li').evaluateAll((caixas) => caixas.map((caixa) => Math.round(caixa.getBoundingClientRect().width)));
    expect(larguras).toEqual([larguras[0], larguras[0]]);

    await pagina.locator('.counter .brand').click();
    await expect(carros).toHaveCount(8);

    for (const [width, height, presa] of [[1280, 800, true], [1024, 768, true], [1920, 1080, true], [1280, 700, false]]) {
        await pagina.setViewportSize({ width, height });
        await pagina.locator('.panel-bottom').evaluate((painel) => { painel.style.minHeight = '3000px'; });
        await pagina.evaluate(() => window.scrollTo(0, 1500));

        if (!presa) {
            await expect.poll(async () => (await topo()).bottom, `${width} x ${height}`).toBeLessThan(0);
            continue;
        }

        // Presa no alto, ou subida só o bastante para sobrarem 14rem ao detalhe. A altura é medida de novo depois que a janela muda.
        await expect.poll(async () => {
            const { top, bottom } = await topo();

            return top <= 0 && Math.abs(bottom - Math.min(bottom - top, height - 224)) < 2;
        }, `${width} x ${height}`).toBe(true);

        // Voltando pelo teclado, a linha focada chega por cima, do lado que a parte presa cobre.
        const ultima = pagina.locator('.agenda-row').last();
        await pagina.locator('.panel-more .link').first().evaluate((link) => link.focus());
        await pagina.evaluate(() => window.scrollTo(0, 1500));
        await pagina.keyboard.press('Shift+Tab');
        await expect(ultima).toBeFocused();
        await expect.poll(async () => (await ultima.boundingBox()).y - (await topo()).bottom, `foco em ${width} x ${height}`).toBeGreaterThanOrEqual(-1);
    }

    await pagina.setViewportSize({ width: 375, height: 667 });
    const linha = pagina.getByRole('region', { name: 'Carros por dia' });
    await linha.focus();
    await pagina.keyboard.press('ArrowRight');
    await expect.poll(() => linha.evaluate((area) => area.scrollLeft)).toBeGreaterThan(0);
    // A placa continua à vista com os dias rolados até o fim.
    await linha.evaluate((area) => { area.scrollLeft = area.scrollWidth; });
    expect((await pagina.locator('.timeline-rows .timeline-car').first().boundingBox()).x).toBe(0);
    await contexto.close();
});

const pedido = (rotulo) => async (pagina) => pagina.getByLabel(rotulo).check();
const PAGINAS = [
    { nome: 'site', rota: '', preparar: (pagina) => expect(pagina.locator('#agora')).toHaveText('qua 06/01 10:00') },
    { nome: 'site-sem-atraso', rota: '', preparar: async (pagina) => { await pedido('Mobi, de 11 a 13')(pagina); await pagina.locator('#hora').fill('0'); } },
    { nome: 'site-tudo-atrasado', rota: '', preparar: async (pagina) => { await pedido('Compass, de 15 a 17')(pagina); await pagina.locator('#hora').fill('104'); } },
    {
        nome: 'site-sem-script', rota: '', semScript: true, async preparar(pagina) {
            await expect(pagina.locator('#hora')).toBeHidden();
            await expect(pagina.locator('#frota .timeline-rows > li')).toHaveCount(6);
            await pedido('Compass, de 15 a 17')(pagina);
            await expect(pagina.locator('.r-atraso')).toBeVisible();
            await expect(pagina.locator('.g-atraso')).toBeVisible();
            await expect(pagina.locator('.r-cruza')).toBeHidden();
        },
    },
    { nome: 'design-system', rota: 'design-system.html' },
];

for (const pagina of PAGINAS) {
    test(`site ${pagina.nome}`, async ({ browser, browserName }) => conferir({ browser, browserName }, { ...pagina, conta: null, recarregar: true }));
}

test('site composição: linha de borda a borda, título de placa e, no celular, placa e régua presas', async ({ page }) => {
    if (!process.env.E2E_PUBLICADA) {
        await servirPagina(page.context());
    }

    await page.goto(SITE);
    await expect(page.locator('#agora')).toHaveText('qua 06/01 10:00');

    for (const [width, height] of [[375, 667], [768, 1024], [1280, 800], [1440, 900], [1920, 1080]]) {
        await page.setViewportSize({ width, height });
        const fora = await page.evaluate(() => {
            const largura = document.documentElement.clientWidth;
            const titulos = [...document.querySelectorAll('h1, h2, h3')].filter((titulo) => parseFloat(getComputedStyle(titulo).fontSize) > 28);
            const linhas = [...document.querySelectorAll('.timeline')].filter((linha) => {
                const { left, right } = linha.getBoundingClientRect();
                const { borderLeftWidth, borderRadius } = getComputedStyle(linha);

                return left !== 0 || Math.abs(right - largura) > 1 || borderLeftWidth !== '0px' || borderRadius !== '0px';
            });

            return [...titulos, ...linhas].map((elemento) => elemento.outerHTML.slice(0, 80));
        });
        expect(fora, `${width} px`).toEqual([]);

        // Do título aos contadores, o exemplo cabe na primeira dobra do computador.
        if (width >= 1280) {
            expect((await page.locator('#frota').boundingBox()).y + (await page.locator('#frota').boundingBox()).height, `dobra em ${width} x ${height}`).toBeLessThanOrEqual(height);
        }
    }

    await page.setViewportSize({ width: 375, height: 667 });
    const contadores = await page.locator('.frota .board-item:not(.proxima)').evaluateAll((itens) => itens.map((item) => item.getBoundingClientRect().toJSON()));
    expect(new Set(contadores.map(({ top }) => Math.round(top))).size).toBe(2);
    expect(new Set(contadores.map(({ left }) => Math.round(left))).size).toBe(2);
    expect(contadores[0].top).toBeGreaterThan((await page.locator('.timeline-rows').first().boundingBox()).y);

    const regiao = page.getByRole('region', { name: /^Exemplo de linha do tempo/ });
    const carro = page.locator('#frota .timeline-rows .timeline-car').first();
    await regiao.evaluate((area) => { area.scrollLeft = area.scrollWidth; });
    expect(await carro.boundingBox()).toMatchObject({ x: 0, width: 96 });

    // A linha de agora volta à vista quando a régua anda.
    await page.locator('#hora').fill('60');
    await expect.poll(async () => (await page.locator('#frota .timeline-now').first().boundingBox()).x).toBeGreaterThanOrEqual(90);
    await carro.evaluate((placa) => window.scrollTo(0, placa.getBoundingClientRect().top + scrollY));
    expect((await page.locator('.timeline-ruler').boundingBox()).y).toBe(0);
});

test('site movimento da etiqueta Atrasada', async ({ page }) => {
    await page.addInitScript(() => {
        window.animadas = [];
        document.addEventListener('animationstart', ({ animationName, target }) => animationName === 'estica' && window.animadas.push(target.className));
    });

    if (!process.env.E2E_PUBLICADA) {
        await servirPagina(page.context());
    }

    await page.goto(SITE);
    await expect(page.locator('#agora')).toHaveText('qua 06/01 10:00');

    // Na abertura o tempo anda até quarta e só o carro que passa da hora se mexe, uma vez. A legenda fica parada.
    expect(await page.evaluate(() => window.animadas)).toEqual(['timeline-bar status-late']);
    expect(await page.locator('.timeline-legend .status-late').evaluateAll((etiquetas) => etiquetas.flatMap((etiqueta) => etiqueta.getAnimations()).length)).toBe(0);

    // A barra cresce aos poucos: no meio do caminho o corte está entre o começo e o fim.
    const corte = await page.evaluate(() => {
        const regua = document.getElementById('hora');

        for (const hora of [41, 42]) {
            regua.value = hora;
            regua.dispatchEvent(new Event('input'));
            document.body.getBoundingClientRect();
        }

        const barra = document.querySelector('.timeline-bar.status-late');
        const [movimento] = barra.getAnimations().filter(({ animationName }) => animationName === 'estica');
        movimento.pause();

        return [0, 100, 250, 400].map((instante) => {
            movimento.currentTime = instante;

            return Number(getComputedStyle(barra).clipPath.match(/([\d.]+)%/)?.[1] ?? 0);
        });
    });
    expect(corte[0]).toBe(90);
    expect(corte[1]).toBeLessThan(corte[0]);
    expect(corte[2]).toBeLessThan(corte[1]);
    expect(corte[3]).toBeLessThan(corte[2]);
    expect(corte[3]).toBeGreaterThan(0);
});

test('a medida reprova página quebrada de propósito', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 667 });
    const reprova = async (corpo, esperado, alvoMinimo = 24) => {
        await page.setContent(`<!DOCTYPE html><body style="margin:0;font:16px/1.4 sans-serif">${corpo}`);
        expect((await page.evaluate(medir, { alvoMinimo })).join('\n')).toMatch(esperado);
    };

    await reprova('<div style="width:500px">largo</div>', /^rolagem lateral/);
    await reprova('<div style="overflow-x:auto"><p style="width:600px;text-align:right">tabela que rola</p></div>', /texto cortado na largura/);
    await reprova('<p style="width:60px;overflow:hidden;white-space:nowrap">Oficina atrasada</p>', /texto cortado na largura/);
    await reprova('<p style="height:20px;overflow:hidden">Uma frase<br>e a segunda linha</p>', /texto cortado na altura/);
    await reprova('<p style="width:60px;overflow-wrap:anywhere">Manutenção</p>', /palavra partida/);
    // min-content parte no hífen em qualquer fonte; largura em px dependia da letra de cada sistema.
    await reprova('<p style="width:min-content">T-Cross</p>', /palavra partida/);
    await reprova('<p>Fiat Mobi</p><p style="margin-top:-38px">ABC1D23</p>', /textos sobrepostos/);
    await reprova('<p>Fiat Mobi</p><button style="position:absolute;top:10px;left:20px;height:30px">ok</button>', /texto sob outra peça/);
    await reprova('<button style="height:30px">um</button><button style="height:30px;margin-left:-20px">dois</button>', /peças sobrepostas/);
    await reprova('<button style="width:16px;height:16px;padding:0">x</button>', /alvo pequeno/);
    await reprova('<button style="width:60px;height:30px">sair</button>', /alvo pequeno/, 44);
    await reprova('<button style="height:30px">sair</button><div style="position:fixed;inset:0"></div>', /controle inalcançável/);
    await reprova('<dialog style="position:fixed;top:0;height:900px;max-height:none"><button style="height:30px">ok</button></dialog><script>document.querySelector("dialog").showModal()</script>', /passa da tela/);
    await reprova('<input placeholder="Em branco: km livre" style="font:16px sans-serif;width:60px;height:30px">', /campo cortado/);
    await reprova('<input inputmode="decimal" value="R$ 1.120,00" style="font:16px sans-serif;width:60px;height:30px">', /campo cortado/);
    await reprova('<img src="data:image/png;base64,AAAA" alt="">', /imagem quebrada/);
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await reprova('<p style="transition:color 1s">muda</p>', /movimento com reduce/);
    await page.setContent('<!DOCTYPE html><body><p>Fiat Mobi</p><button style="height:30px">Reservar</button>');
    expect(await page.evaluate(medir)).toEqual([]);
    // Só a área nomeada da linha do tempo pode ter texto que se alcança rolando de lado.
    await page.setContent('<!DOCTYPE html><body><div class="timeline" role="region" aria-label="Carros por dia" tabindex="0" style="overflow-x:auto"><p style="width:600px;text-align:right">sáb 02</p></div>');
    expect(await page.evaluate(medir)).toEqual([]);
});
