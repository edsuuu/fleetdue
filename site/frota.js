const frota = document.getElementById('frota');
const regiao = frota.querySelector('[role=region]');
const regua = document.getElementById('hora');
const botao = document.getElementById('passar');
const parado = matchMedia('(prefers-reduced-motion: reduce)').matches;
const semana = ['seg', 'ter', 'qua', 'qui', 'sex', 'sáb', 'dom'];
const estados = { reserved: 'Reservada', open: 'Na rua', late: 'Atrasada', maintenance: 'Manutenção', closed: 'Encerrada' };

const dia = (hora) => Math.floor(hora / 24);
const curta = (hora) => `${String(4 + dia(hora)).padStart(2, '0')}/01 ${String(hora % 24).padStart(2, '0')}:00`;
const longa = (hora) => `${semana[dia(hora) % 7]} ${curta(hora)}`;

const barras = [...frota.querySelectorAll('.timeline-bar')].map((elemento) => ({
    elemento,
    carro: elemento.closest('.timeline-row').querySelector('.timeline-name').textContent,
    de: Number(elemento.dataset.de),
    ate: Number(elemento.dataset.ate),
    voltou: Number(elemento.dataset.voltou ?? elemento.dataset.ate),
    oficina: 'oficina' in elemento.dataset,
}));

function situar({ de, ate, voltou, oficina }, agora) {
    if (agora >= voltou) {
        return { estado: 'closed', fim: voltou, detalhe: `${oficina ? 'saiu' : 'voltou'} ${curta(voltou)}` };
    }

    if (oficina) {
        return { estado: 'maintenance', fim: ate, detalhe: `até ${curta(ate)}` };
    }

    if (agora < de) {
        return { estado: 'reserved', fim: ate, detalhe: `sai ${curta(de)}` };
    }

    // Como no sistema: carro que passou da hora ocupa a agenda inteira até voltar.
    return agora < ate ? { estado: 'open', fim: ate, detalhe: `volta ${curta(ate)}` } : { estado: 'late', fim: 336, detalhe: `era para ${curta(ate)}` };
}

// No celular os dias rolam por dentro: a linha não pode sair da parte à vista.
function acompanhar(agora) {
    const dias = regiao.querySelector('.timeline-track').clientWidth;
    const espaco = regiao.clientWidth - (regiao.scrollWidth - dias);
    const linha = (agora / 336) * dias;

    if (linha < regiao.scrollLeft || linha > regiao.scrollLeft + espaco) {
        regiao.scrollLeft = linha - espaco / 2;
    }
}

function mostrar(agora) {
    const vistas = barras.map((barra) => ({ ...barra, ...situar(barra, agora) }));

    for (const { elemento, de, estado, fim, detalhe } of vistas) {
        elemento.className = `timeline-bar status-${estado}`;
        elemento.style.gridColumn = `${de + 1} / ${fim + 1}`;
        elemento.querySelector('.timeline-code').textContent = estados[estado][0];
        elemento.querySelector('.timeline-text > span').textContent = estados[estado];
        elemento.querySelector('.timeline-who').textContent = detalhe;
    }

    const hoje = (hora) => dia(hora) === dia(agora);
    const [proxima] = vistas.filter(({ estado }) => ['open', 'reserved'].includes(estado)).sort((a, b) => a.ate - b.ate);
    const contas = {
        hora: proxima ? longa(proxima.ate) : 'nenhuma',
        carro: proxima?.carro ?? 'todos no pátio',
        saem: vistas.filter(({ estado, de }) => estado === 'reserved' && hoje(de)).length,
        voltam: vistas.filter(({ estado, ate }) => estado === 'open' && hoje(ate)).length,
        atrasadas: vistas.filter(({ estado }) => estado === 'late').length,
        oficina: vistas.filter(({ estado, de }) => estado === 'maintenance' && de <= agora).length,
    };

    for (const [nome, valor] of Object.entries(contas)) {
        frota.querySelector(`[data-conta="${nome}"]`).textContent = valor;
    }

    frota.querySelector('[data-conta="atrasadas"]').parentNode.classList.toggle('is-attention', contas.atrasadas > 0);
    frota.querySelectorAll('.timeline-day').forEach((coluna, indice) => coluna.classList.toggle('is-today', indice === dia(agora)));
    frota.style.setProperty('--at', agora);
    acompanhar(agora);
    document.getElementById('agora').textContent = longa(agora);
    regua.value = agora;
    regua.setAttribute('aria-valuetext', `${longa(agora)}, atrasadas: ${contas.atrasadas}`);
}

let quadro = 0;

function parar() {
    cancelAnimationFrame(quadro);
    botao.setAttribute('aria-pressed', 'false');
}

function passar(de, ate, duracao) {
    const inicio = performance.now();
    parar();
    botao.setAttribute('aria-pressed', 'true');

    const andar = (instante) => {
        const parte = Math.min(Math.max(instante - inicio, 0) / duracao, 1);
        mostrar(Math.round(de + (ate - de) * parte));

        if (parte === 1) {
            parar();
            return;
        }

        quadro = requestAnimationFrame(andar);
    };

    quadro = requestAnimationFrame(andar);
}

regua.addEventListener('input', () => {
    parar();
    mostrar(Number(regua.value));
});

// Quem rola os dias com o dedo não disputa com o relógio.
regiao.addEventListener('pointerdown', parar);

botao.addEventListener('click', () => {
    if (botao.getAttribute('aria-pressed') === 'true') {
        parar();
        return;
    }

    const de = Number(regua.value) === 335 ? 0 : Number(regua.value);
    passar(de, 335, (335 - de) * 45);
});

document.querySelectorAll('[data-com-script]').forEach((elemento) => { elemento.hidden = false; });
// Com movimento reduzido o tempo só anda pela régua.
botao.hidden = parado;

if (parado) {
    mostrar(58);
} else {
    mostrar(8);
    passar(8, 58, 2200);
}

frota.classList.add('anda');
