# fleetdue: plano do painel novo

Escrito em 25/12/2026. O plano do produto, já cumprido, está em `docs/plano-produto.md`.

## Objetivo

O dono pediu em 24/12/2026: "Cada projeto precisa ter um design, system design diferente, eu vi alguns com o mesmo design só muda a cor, revisa todos e corrija". O painel do fleetdue tem a mesma casca de outros três projetos: barra lateral de links, título, botão à direita e lista com borda.

O painel passa a ser a linha do tempo da frota. Em cima, carros nas linhas e dias nas colunas. Embaixo, o detalhe do que foi tocado. O menu é a faixa de contadores do balcão. A página do projeto muda pouco: letra, título pequeno, linha de borda a borda e roteiro próprio.

Não muda: regra de negócio, tabela, migration, rota, permissão e texto de erro das regras. Nenhuma migration nova.

## Regras para quem executa

- Branch `work/design`. Confira `git remote -v` e `git branch --show-current` antes de cada push. Só essa branch, sem force. Nada de PR, merge ou deploy.
- Comando pesado passa pela fila: `python3 ../programa/bin/vez pesado 1 <comando>`. Vale para `composer check`, `npm ci`, `npm run build` e `php artisan test`.
- Navegador não abre no Mac. Tela se prova no GitHub Actions: `gh run watch <id> -R edsuuu/fleetdue -i 30`, depois `gh run download <id> -R edsuuu/fleetdue -D <pasta temporária>` e as fotos lidas uma a uma.
- Temporário só em `mktemp -d /private/tmp/fleetdue-XXXXXX`, apagado pelo caminho por extenso no fim.
- Código, classes e nomes em inglês. Texto de tela, comentário e documento em português. Nenhuma dependência nova.
- Commit pequeno, uma linha, `tipo: descrição`, sem coautor.
- Arquivo, foto e commit sem chave, senha, e-mail, nome de pessoa ou caminho de máquina. Os dados das fotos são os de `tests/e2e/preparar.php`, todos gerados.
- Cada etapa registra o que decidiu em `docs/decisoes.md`, na seção `## Painel novo`.
- O que não foi executado é escrito como não testado.

## Defeitos achados

Lidos no código e nas fotos de `docs/evidencias/design/`. Nada foi executado nesta etapa.

| Nº | Defeito | Onde |
|---|---|---|
| D1 | Casca repetida: barra lateral de 240 px com três grupos de links, gaveta no celular | `resources/views/layouts/app.blade.php:33-57`, `resources/views/components/sidebar.blade.php`, `app/View/Components/Sidebar.php`, `site/components.css:201-221` |
| D2 | Toda tela abre com título, botão à direita e lista com borda | `resources/views/components/page-header.blade.php`, usado em 16 telas |
| D3 | Conteúdo preso a 1280 px e encostado à esquerda: em 1920 sobra um terço da tela vazio | `site/components.css:203` |
| D4 | Listas do dia em colunas de 22rem: em 1440 a terceira coluna fica vazia e "Multas pendentes" desce sozinha | `site/components.css:294`, foto `hoje-1440-claro.jpg` |
| D5 | Texto de 14 px a partir de 768 px e 12 px em selo, cabeçalho de tabela e rótulo de ficha (11 regras). A ficha pede 16 px | `site/components.css:20`, `site/tokens.css:55-56` |
| D6 | Archivo e IBM Plex Mono, que outros projetos usam | `site/tokens.css:7-11` e `52-53`, `site/fonts/` |
| D7 | Linha do tempo dentro de caixa com canto de 12 px | `site/components.css:322` |
| D8 | No celular os 14 dias se espremem em 300 px e as barras viram uma letra | `site/components.css:335`, foto `hoje-375-claro.jpg` |
| D9 | "Atrasada" é vermelho-claro. A ficha pede amarelo de sinalização com contorno de 2 px, porque o amarelo dá 1,72 contra o fundo claro | `site/tokens.css:44-45`, `site/components.css:130` e `355` |
| D10 | Botão e campo com 40 px; os 44 px só entram com `pointer: coarse` | `site/tokens.css:75`, `site/components.css:91` |
| D11 | O teste de telas aceita alvo de 24 px também no toque | `tests/e2e/telas.spec.js:257` |
| D12 | O teste não abre 1280 x 800 e não fotografa 1024, 1280 nem 1920 | `tests/e2e/telas.spec.js:17-22` |
| D13 | O CI só roda na `main` e em PR e não guarda foto: nesta branch não há prova de tela | `.github/workflows/ci.yml:3-6` e `36-56` |
| D14 | Sombra em menu, diálogo, aviso e gaveta. A ficha pede borda de 1,5 px e nenhuma sombra | `site/tokens.css:50`, `site/components.css:184`, `210`, `234`, `259` |
| D15 | Página: título de até 128 px com sublinhado amarelo e subtítulos de até 80 px | `site/estilo.css:9-11` |
| D16 | Página: mesmo roteiro de outro projeto (regra de conflito, ciclo, galeria de oito telas, instalar) | `site/index.html`, seções `pedido-duplo`, `telas`, `conta`, `instalar` |
| D17 | Design system documenta "Menu lateral" e "Cabeçalho de página" | `site/design-system.html:254-325` |
| D18 | O teste exige cinza puro nos neutros; os valores da ficha (`#F8F9FA`, `#C9CED4`) são neutros frios e reprovam | `tests/Unit/DesignTokensTest.php:92-96` |

Testes presos à casca antiga, que mudam junto: `tests/Feature/LayoutTest.php:31-63` (classe `nav-item`), `tests/Feature/Today/PanelTest.php:85-86` (`href="#lista-..."`), `tests/Feature/Contract/ContractTest.php:81` (`class="sidebar`), `tests/e2e/telas.spec.js:234` e `480-497` (gaveta) e `tests/e2e/roteiro.spec.js:116`, `348` e `360` (links do menu).

## Desenho

### Painel em 1440

```
| [fleet|due]  1 Retiradas  1 Devoluções  [1 Atrasadas]  [1 Não retiradas]  2 Oficina  [2 Revisões]  13 Multas   [Nova reserva] [Cadastros v] |
| agora: qui 24/12 10:00  ====[||]========================================================================================================= |
| Frota       [qui 24] sex 25  sáb 26  dom 27  seg 28  ter 29  qua 30  qui 31  sex 01  sáb 02  dom 03  seg 04  ter 05  qua 06               |
| HRV0K34 Onix   [N]                                  [ Reservada ]                                                                        |
| EEA3F46 Compass [ ATRASADA, era para 23/12 ============================================================================================ ] |
| ...8 carros, 40 px cada                                                                    Anterior  página 1 de 4  Próxima  Ver em tabela |
|------------------------------------------------------------------------------------------------------------------------------------------|
| Atrasadas  1                                                                                                                              |
| EEA3F46  Sr. Augusto Velasques Torres   Era para voltar em 23/12 10:00                                                                    |
```

- **Sem barra lateral e sem cabeçalho de página.** A primeira faixa é o menu: a marca leva ao painel, os sete contadores filtram, "Nova reserva" é o botão e "Cadastros" abre o menu.
- **Metade de cima.** Linha do tempo de borda a borda, sem caixa. Em tela com 1024 px ou mais de largura e 720 px ou mais de altura ela fica presa no alto enquanto a metade de baixo rola com a página. Não há rolagem interna.
- **Metade de baixo.** O detalhe do que foi tocado: a lista do contador, o carro ou a locação. Tabela só aqui.
- **Contador.** É um link para `/hoje?lista=<chave>`. Marca `aria-current`, restringe a linha do tempo aos carros da lista e mostra a lista embaixo. Sem contador escolhido, embaixo ficam as listas com alerta que não estão vazias; se todas estiverem vazias, a de retiradas.
- **Carro.** A placa na linha do tempo leva a `/hoje?carro=<id>`: a linha do tempo fica só com ele e embaixo aparecem as ocupações dele em tabela, com o link para a frota.
- **Locação.** A barra continua levando a `/locacoes/{id}`. Essa tela mostra em cima a faixa do carro (cabeçalho de dias e uma linha) e embaixo a ficha. Retirada e devolução seguem o mesmo arranjo.
- **Régua da hora.** `input type="range"` de 0 a 335, passo de 1 h. Setas andam 1 h; Page Up e Page Down, 24 h. O valor é lido em palavras (`aria-valuetext`: "sex 25/12 14:00: 2 saem, 1 volta até lá"). Mover a régua desloca a linha "agora" e marca em amarelo o que vence até a hora escolhida. O estado gravado não muda e os contadores continuam os de hoje. Sem JavaScript a régua não aparece e a linha fica em "agora".

### Para onde vai cada item do menu antigo

| Item | Novo lugar |
|---|---|
| Hoje | A marca, no começo da faixa |
| Disponibilidade | Link "Buscar carro livre" no cabeçalho da linha do tempo. A rota `/disponibilidade` fica |
| Nova reserva | Botão na faixa |
| Locações | Link "Todas as locações" no pé da metade de baixo |
| Frota | Cabeçalho da coluna de placas ("Frota") e a placa de cada carro |
| Manutenções, Multas | Contadores; cada lista termina com o link para a tela completa |
| Clientes, Tarifas, Usuários | Menu "Cadastros". Tarifas e Usuários só para quem tem permissão, como hoje |
| Configurações, Sair | No mesmo menu, abaixo de um fio, com o nome da pessoa |

Decisão: a ficha fala em cinco contadores e menu de três itens. Ficam os sete contadores que já existem, porque cada um é um número verdadeiro com teste, e a conta da pessoa entra no menu, porque não há outro lugar sem barra lateral.

### Painel em 375

- Faixa: marca, "Nova reserva" e "Cadastros" numa linha. Os contadores vêm em duas colunas, número e nome na mesma linha, 44 px cada.
- Linha do tempo: a coluna das placas fica presa à esquerda com 96 px e os dias rolam de lado dentro da área da linha, com 64 px por dia. A área tem `role="region"`, nome acessível e `tabindex="0"`. A página em volta não rola de lado. Linha de carro de 48 px.
- A régua fica presa no alto da área.
- Nas telas de dentro (ficha, vistoria, cadastros) os contadores viram um link só, "Balcão", com o total em alerta.

### Telas de cadastro

Clientes, frota, tarifas, usuários, manutenções, multas, busca, configurações: mesma faixa no alto e conteúdo em largura inteira, sem linha do tempo. O título vira uma linha de 28 px com a ação ao lado, sem o fio de `page-header`. Tabela ocupa a largura da janela; formulário longo em duas colunas a partir de 1024 px.

### Página do projeto

- Título de 28 px: "Todo carro tem hora de voltar", ao lado da marca. Sem sublinhado amarelo.
- Navegação: uma placa azul de orientação com três destinos (Telas, Instalar, Código).
- A linha do tempo de exemplo encosta nas duas bordas da janela, sem caixa. Em 375 px, placas presas à esquerda, dias rolando por dentro e os contadores em duas fileiras de dois, embaixo.
- Seções, em ordem: o dia na linha (com o pedido recusado sobre a mesma linha), retirada, devolução com vistoria, a conta, instalar. A galeria de oito telas sai; cada passo leva a foto dele.
- Fecho: a última coluna da linha. A conta fechada e o instalar lado a lado, sob um cabeçalho de dia.
- A cena de abertura roda uma vez, tem pausar e repetir, e para quando a pessoa mexe. Isso já existe em `site/frota.js` e fica.

### Design system

Tokens em `site/tokens.css`, com os nomes de hoje. Só mudam os valores.

| Papel | Token | Claro | Escuro |
|---|---|---|---|
| fundo | `--color-paper` | `#F8F9FA` | `#101418` |
| superfície | `--color-surface` | `#FFFFFF` | `#171C21` |
| texto | `--color-ink` | `#15191C` | `#E9EDF1` |
| texto suave | `--color-ink-soft` | `#4A5560` | `#A7B0BA` |
| destaque | `--color-plate` | `#0A3D91` | `#8FB4FF` |
| sobre o destaque | `--color-on-plate` | `#FFFFFF` | `#0B1220` |
| linha | `--color-line` | `#C9CED4` | `#2B323A` |
| sinalização | `--color-signal` e `--color-on-signal` | `#F2B705` e `#15191C` | iguais |

- `--color-surface` no escuro é valor novo, não está na ficha: medir no teste de tokens.
- Borda de campo e de botão vazado usa `texto suave`. O token `--color-field-border` passa a apontar para ele.
- Atrasada e "vence até lá": fundo `--color-signal`, texto `--color-on-signal`, contorno de 2 px em `--color-on-signal`. Reservada, na rua, encerrada e manutenção mantêm os pares de hoje, medidos de novo contra o fundo novo. O vermelho fica só em erro e recusa.
- Letra: Overpass 400, 700 e 800 na tela inteira; Overpass Mono 400 e 500 na placa, nas horas e no dinheiro. Tamanhos: 28 px no título, 20 px nos contadores, 16 px no texto. O menor texto é 14 px, só em rótulo de coluna e selo. Os tokens `--size-xs` e `--size-sm` sobem para 14 e 16 px.
- Medidas: borda de 1,5 px; raio 3 na barra e nos controles, 6 na placa e no cartão; nenhuma sombra. Menu, diálogo e aviso se separam do fundo por borda de 1,5 px em `texto`. Altura de controle de 44 px em qualquer aparelho. Linha de carro de 40 px com mouse e 48 px com toque.
- Movimento: ao mover a régua as barras trocam de estado sem transição. Ao soltar, a linha "agora" assenta em 120 ms. Com `prefers-reduced-motion`, nada anima.
- Componentes, cada um com normal, sob o mouse, foco, pressionado e desabilitado: barra de locação (cinco estados, letra e palavra, manutenção com hachura), placa do carro, régua da hora, contador (zero, com número, em alerta, escolhido), placa de orientação, menu de cadastros.
- Fora: rótulo pequeno em caixa alta sobre título, seta no fim de link, cartões iguais em grade. Caixa alta só em "BRASIL", na placa.

## Decisões caras de desfazer

1. **Como a locação aparece embaixo.** Opções: estado do componente no painel, ou a rota `/locacoes/{id}` com a faixa do carro em cima. Escolha: a rota. Não cria estado novo, o endereço continua copiável e as telas de retirada e devolução não mudam de lugar.
2. **Linha do tempo presa.** Opções: duas áreas com rolagem interna, ou `position: sticky` com a página rolando. Escolha: sticky. Rolagem dentro de rolagem prende o teclado e o leitor de tela. Em janela baixa (menos de 720 px) ela solta.
3. **Linha do tempo no celular.** Opções: espremer os 14 dias, como hoje, ou rolar de lado por dentro. Escolha: rolar, com as placas presas. É o que a ficha manda e a barra passa a caber a palavra. A medida do teste ganha uma exceção só para essa área nomeada.
4. **Filtro do contador.** Opções: filtrar no navegador ou na consulta. Escolha: na consulta, por `whereKey` nos carros da lista, porque a linha do tempo é paginada. `VehicleSchedule` não muda.
5. **Fotos de tela.** Opções: rodar no Mac ou no Actions. Escolha: Actions, por ordem do dono. O repositório é público e não gasta minutos.

## Etapas

### Etapa 1: a prova e o esqueleto do painel

O maior risco é o arranjo em duas metades: linha do tempo presa, rolagem lateral só dentro dela e filtro pelo contador, de 320 a 1920 px e em 1280 x 800, nos três motores. Esta etapa prova ou derruba isso antes de qualquer acabamento.

**Arquivos**

- `.github/workflows/ci.yml`: gatilho `push` também em `work/**` e `workflow_dispatch`. No job `telas`: `E2E_PRINTS` apontando para uma pasta do runner e um passo `actions/upload-artifact`, preso por SHA como os outros, com `if: always()`. Job novo `midia`, só por `workflow_dispatch`: instala `ffmpeg`, roda `npx playwright test roteiro --project=chromium` e guarda `site/midia` como artefato.
- `tests/e2e/telas.spec.js`: medidas com mouse passam a `[1024, 768], [1280, 800], [1440, 900], [1920, 1080]`; `COM_PRINT` passa a ter as sete larguras; no aparelho de toque o alvo mínimo é 44 px e com mouse continua 24 px; exceção de "texto cortado na largura" só para descendente de `.timeline[role=region]`; o escopo de menu aberto troca `.sidebar.is-open` pelo menu novo; os casos `menu` e `menu-da-conta` viram `menu-de-cadastros`; casos novos `hoje-atrasadas` (`/hoje?lista=overdue`) e `hoje-carro`. Foto extra só da primeira dobra de `/hoje` em 1440 x 900 e 375 x 667, tema claro. O caso "a medida reprova página quebrada de propósito" ganha alvo de 30 px reprovado no toque e texto cortado dentro da área nomeada aceito.
- `resources/views/layouts/app.blade.php`: sai `x-sidebar`, `topbar` e o `x-data` da gaveta; entra `<x-counter />` antes do `<main>`. O valor `layout="sidebar"` passa a se chamar `layout="counter"` em `app/View/Components/Layout.php` e nas 20 views de rota.
- `app/View/Components/Counter.php` e `resources/views/components/counter.blade.php`: a faixa. As sete contagens saem de um lugar só: mova as consultas de `app/Livewire/Today/Index.php:31-87` para uma classe `app/Services/CounterBoard.php` com `lists(): array`, usada pela faixa e pelo painel. As consultas não mudam. O menu de cadastros reaproveita a regra de rota e permissão de `Sidebar.php:50-63`.
- Apagar `app/View/Components/Sidebar.php`, `resources/views/components/sidebar.blade.php` e `resources/views/components/user-menu.blade.php`.
- `app/Livewire/Today/Index.php`: propriedades `#[Url(as: 'lista')] public string $list = ''` e `#[Url(as: 'carro')] public ?int $vehicle = null`, validadas contra as chaves conhecidas e contra `Vehicle::whereKey`. Valor desconhecido cai no padrão, sem erro.
- `app/Livewire/Availability/Timeline.php`: propriedade `#[Reactive] public ?array $vehicleIds = null`. Quando não é nula, `->whereKey($vehicleIds)` na consulta da linha 38. Nada mais muda.
- `resources/views/livewire/today/index.blade.php` e `resources/views/components/timeline.blade.php`: as duas metades, a área rolável nomeada e a placa como link.
- `site/components.css`: sai o bloco da casca e do menu lateral (linhas 201 a 221) e o limite de `.main`; entram `.counter`, `.panel-top`, `.panel-bottom` e a linha do tempo rolável. Nesta etapa com os tokens de hoje.
- Testes: `tests/Feature/LayoutTest.php` (o menu de cadastros no lugar de `nav-item`; atendente não vê Tarifas nem Usuários; `aria-current` no contador escolhido), `tests/Feature/Today/PanelTest.php` (contador como link `?lista=`; lista filtrada; carro escolhido), `tests/Feature/Availability/TimelineTest.php` (um caso para `vehicleIds`), `tests/Feature/Contract/ContractTest.php:81`.

**Comportamento**

- `/hoje` abre sem barra lateral, com a faixa, a linha do tempo e as listas embaixo.
- `/hoje?lista=overdue` mostra só os carros atrasados na linha do tempo e só a lista "Atrasadas" embaixo. `/hoje?lista=xyz` se comporta como `/hoje`.
- Todas as outras telas abrem com a faixa nova e o conteúdo de antes, ainda sem acabamento.
- Com teclado: Tab passa pela marca, contadores, botão e menu, depois entra na área da linha do tempo, que rola com as setas.

**Pronto quando**

- `python3 ../programa/bin/vez pesado 1 composer check` termina sem falha.
- `git grep -n "sidebar" -- app resources tests site` não devolve nada.
- O run do Actions na branch passa no job `telas` nos três motores, com 1280 x 800 na lista de medidas.
- As fotos baixadas de `hoje`, `hoje-atrasadas` e `hoje-carro` em 320, 375, 768, 1024, 1280, 1440 e 1920 px foram abertas uma a uma: sem rolagem lateral da página, linha do tempo em cima, detalhe embaixo, nome de carro inteiro em 1280.
- Se o arranjo preso reprovar em algum motor, a etapa registra o que caiu em `docs/decisoes.md` e solta a linha do tempo nesse caso, antes de seguir.

### Etapa 2: design system

Troca letra, cor e medida de todos os componentes. Depende da etapa 1, porque o esqueleto já está no lugar.

**Arquivos**

- `site/fonts/`: saem os cinco WOFF2 de Archivo e IBM Plex Mono e os dois `OFL-*.txt`. Entram `overpass-latin-{400,700,800}-normal.woff2`, `overpass-mono-latin-{400,500}-normal.woff2`, `OFL-overpass.txt` e `OFL-overpass-mono.txt`. Origem: `npm pack @fontsource/overpass@6.0.0` e `npm pack @fontsource/overpass-mono@6.0.0` numa pasta temporária, sem virar dependência. As duas versões constam como OFL-1.1 no registro do npm; o texto da licença se confere dentro do pacote. Não testado ainda: se a Overpass tem algarismo tabular e se a Overpass Mono tem o peso 500. Sem tabular, número de tabela vai na Overpass Mono. Sem o 500, usa-se 400 e 600.
- `site/tokens.css`: `@font-face`, cores, tamanhos, raios e alturas da seção "Design system". Sai `--shadow-overlay`.
- `site/components.css`: borda de 1,5 px, raios, altura de 44 px sem depender de `pointer: coarse`, texto de 16 px em qualquer largura (sai a regra da linha 20), `.status-late` em amarelo com contorno, barra de locação, placa, contador, placa de orientação, menu, diálogo e aviso sem sombra, régua da hora com o desenho final.
- `resources/css/app.css`: só se algum token mudar de nome. `resources/css/print.css`: conferir se o contrato usa `--font-ui` e `--font-mono` e não cita Archivo.
- `site/design-system.html`: saem "Menu lateral" e "Cabeçalho de página". Entram contador, régua da hora, barra de locação com os cinco estados, placa de orientação, menu de cadastros e a tabela de tokens nova. Cada controle com os cinco estados.
- `tests/Unit/DesignTokensTest.php`: o caso das linhas 92 a 96 passa a exigir neutro que não seja quente (vermelho menor ou igual ao azul) em vez de cinza puro. Casos novos: `signal` contra `paper` abaixo de 3:1 exige a regra de contorno no CSS; `ink-soft` contra `paper` e `surface` com 4,5:1; `on-signal` contra `paper` com 3:1. Um caso confere que `site/fonts/` só tem Overpass e que nenhum CSS cita Archivo ou IBM Plex.
- `docs/referencias.md:32` e `docs/arquitetura.md:315`: a linha da fonte.

**Comportamento**

- Toda tela na letra Overpass, placa e horas na Overpass Mono, acentos do português inteiros.
- Barra atrasada amarela com contorno escuro nos dois temas. Vermelho só em erro.
- Nenhum botão, campo ou link de linha com menos de 44 px de altura no toque.

**Pronto quando**

- `python3 ../programa/bin/vez pesado 1 php artisan test tests/Unit/DesignTokensTest.php` passa.
- `git grep -n -i "archivo\|ibm plex\|shadow-overlay" -- site resources` não devolve nada.
- O run do Actions passa no job `telas`, com o axe sem violação em 375 e 1440 px, nos dois temas.
- Fotos de `design-system` abertas em 375 e 1440 px, claro e escuro: "ã, õ, ç, é, à, ü" aparecem, a barra atrasada tem contorno e nenhum texto ficou menor que 14 px.

### Etapa 3: as outras telas e a régua da hora

Leva o desenho novo às telas que a etapa 1 deixou só com a faixa. Depende das etapas 1 e 2.

**Arquivos**

- `resources/views/rentals/show.blade.php`, `rentals/pickup.blade.php` e `rentals/return.blade.php`: em cima, `<livewire:availability.timeline :vehicle-ids="[$vehicleId]" :per-page="1" />` em forma de faixa; embaixo, o componente de hoje. O id do carro sai do modelo `Rental` da rota, só para leitura.
- `resources/views/components/timeline.blade.php` e `site/components.css`: variante faixa (sem legenda, sem paginação), a barra da locação aberta marcada com `aria-current`.
- `resources/views/components/page-header.blade.php`: vira uma linha de título de 28 px com as ações ao lado, sem fio e sem subtítulo solto. As 16 telas que o usam não mudam de chamada.
- `resources/views/livewire/**`: tabela em largura inteira; formulário longo (cliente, retirada, devolução, reserva) em duas colunas a partir de 1024 px; nada de coluna estreita no meio da tela larga. Telas de entrada (`components/auth-card.blade.php`) e de erro (`errors/minimal.blade.php`): a placa azul com a faixa amarela continua, com borda de 1,5 px e sem sombra.
- `resources/views/components/settings/layout.blade.php`: as abas de configurações ficam; conferir os 44 px.
- `resources/js/app.js` e `resources/views/components/timeline.blade.php`: a régua. Cada barra leva `data-from`, `data-to` e `data-state`, que o componente já calcula. Um bloco Alpine pequeno move `--at`, liga a classe `is-due` na barra aberta que termina até a hora e na reservada que começa até a hora, e escreve `aria-valuetext`. Page Up e Page Down andam 24 h. A régua nasce com `hidden` e o script a mostra.
- Testes: `tests/Feature/Rentals/ShowTest.php` (a ficha traz a faixa do carro da locação e só ele), `tests/e2e/telas.spec.js` (casos `hoje-regua-adiante` e `ficha-com-faixa`; o caso sem JavaScript para `/hoje`), `tests/e2e/regras.spec.js` (um caso: foco na régua, seta para a direita, Page Down, e o texto lido muda de acordo).

**Comportamento**

- A barra de uma locação leva à ficha, que mostra em cima a linha daquele carro com a barra marcada.
- A régua em "agora" não marca nada além do que já está atrasado. Levada 24 h adiante, marca em amarelo a locação aberta que vence nesse intervalo e a reserva que sai nele. Voltar a régua desfaz. O banco não é tocado.
- Sem JavaScript, `/hoje` mostra tudo parado, sem régua.
- Cada tela ocupa a largura da janela em 1920 px, sem bloco perdido à esquerda.

**Pronto quando**

- `python3 ../programa/bin/vez pesado 1 composer check` termina sem falha.
- O run do Actions passa em `telas` nos três motores e no caso novo de `regras` no Chromium.
- Fotos abertas em 375, 1280 e 1920 px, tema claro, de: ficha reservada, ficha encerrada, retirada, devolução atrasada, reserva nova, clientes, cliente com erro, frota, manutenções, multas, tarifas, usuários, segurança, login, não encontrada. Em nenhuma há texto cortado, coluna estreita ou alvo pequeno.

### Etapa 4: a página do projeto

Mexe só em `site/`. Não depende da etapa 3. A página no ar só muda quando o coordenador juntar na `main`.

**Arquivos**

- `site/index.html`: título de 28 px ao lado da marca; placa de orientação com os três destinos; linha do tempo fora de qualquer caixa; seções na ordem "o dia na linha, retirada, devolução com vistoria, a conta, instalar"; a demonstração "Dois clientes, um carro" passa para dentro da primeira seção; a galeria `telas` sai e cada passo leva a foto dele; o fecho vira a última coluna da linha, com a conta e o instalar lado a lado. Números e textos do recibo e dos pedidos ficam como estão: são os do sistema.
- `site/estilo.css`: saem as regras de `h1` e `h2` das linhas 9 a 11 e o sublinhado; a linha do tempo ocupa 100% da janela; em 375 px, placas presas com 96 px, dias rolando por dentro e contadores em duas fileiras de dois, embaixo.
- `site/frota.js`: só o que a marcação nova exigir. A regra de estados de `situar()` não muda.
- `tests/e2e/telas.spec.js`: os cinco casos `site` continuam; o caso "movimento da etiqueta Atrasada" continua valendo.

**Comportamento**

- A primeira dobra em 1440 x 900 é a linha do tempo de borda a borda, com o título pequeno.
- Sem JavaScript o conteúdo aparece inteiro e parado; o rádio ainda escolhe o pedido.
- Nenhum pedido sai para outro endereço.

**Pronto quando**

- O run do Actions passa nos casos `site`, `site-sem-atraso`, `site-tudo-atrasado`, `site-sem-script`, `design-system` e no do movimento, nos três motores.
- Fotos de `site` abertas em 320, 375, 768, 1024, 1280, 1440 e 1920 px, claro e escuro: nenhum título acima de 28 px, nenhuma caixa em volta da linha, nada rolando de lado fora da linha.
- `python3 ../programa/bin/vez pesado 1 php artisan test tests/Unit/DesignTokensTest.php` passa (a página não busca nada de fora).

### Etapa 5: fecho

Testes inteiros, documentos, fotos novas e revisão das telas por quem não escreveu.

**Arquivos**

- `docs/evidencias/design/`: todas as fotos trocadas pelas do último run, nas sete larguras e nos dois temas. As antigas saem. Mais as duas da primeira dobra, para a folha de prova em cinza.
- `site/midia/`: os oito prints e o vídeo regravados pelo job `midia` do Actions. `tests/e2e/roteiro.spec.js:116`, `348` e `360` trocam os cliques no menu antigo pelos caminhos novos.
- `README.md` e `README.en.md`: a frase da tela inicial e a seção "Desenvolver", com a linha do workflow de telas. `CONTRIBUTING.md`, se citar o menu.
- `docs/arquitetura.md`: a seção de interface (casca, fonte, tokens). `docs/validacao.md`: seção "Painel novo", com comando, número do run e resultado de cada etapa. `docs/decisoes.md`: seção `## Painel novo` completa, com a tabela "para onde foi cada item do menu".
- `docs/checklist-testes.html`: os itens que citam o menu lateral.
- `.github/workflows/ci.yml`: o gatilho `work/**` fica, para a próxima rodada.

**Comportamento**

- Nada novo. Esta etapa não muda tela, só corrige o que a revisão achar.

**Pronto quando**

- `python3 ../programa/bin/vez pesado 1 composer check` passa, com a contagem de testes anotada em `docs/validacao.md`.
- O último run do Actions na branch passa em `check` (PHP 8.4 e 8.5) e em `telas` (três motores, sete larguras).
- `bash bin/conferir-repo.sh` passa. Roda pela fila.
- Nenhum arquivo traz caminho de máquina ou e-mail pessoal (`bin/conferir-repo.sh` confere a árvore e o histórico), e nenhuma foto mostra nome de pessoa real, e-mail real ou caminho de máquina.
- Revisão feita por quem não escreveu, com as fotos de `/hoje` em 1440 x 900 e 375 x 667 convertidas para cinza: não há barra lateral, a linha do tempo está em cima, o detalhe embaixo, e a tela não lembra o molde nem o painel do `hallday`. O resultado fica escrito em `docs/validacao.md`.
- Lista de pendências em `docs/validacao.md`: o que não foi testado e o que depende do dono.

## Riscos

- Linha do tempo presa com a página rolando pode cobrir o foco de quem navega por teclado. Saída: `scroll-padding-top` com a altura da metade de cima; se não bastar, solta.
- `#[Reactive]` no filho da linha do tempo junto com paginação: ao trocar de contador a página tem de voltar para a primeira. Tem teste na etapa 1.
- Firefox e WebKit desenham a régua de jeito diferente (`::-moz-range-*`, `::-webkit-slider-*`). As regras já existem para a página e são reaproveitadas.
- A faixa com sete contadores, botão e menu não cabe numa linha em 1024 px. Lá ela quebra em duas: marca, botão e menu em cima; contadores embaixo.
- Overpass é mais larga que Archivo. Textos que cabiam por pouco em 320 e 1280 px podem quebrar; a medida do teste acusa.
- O job `midia` precisa de `ffmpeg` no runner. Passou na execução [51906299972](https://github.com/edsuuu/fleetdue/actions/runs/51906299972).
