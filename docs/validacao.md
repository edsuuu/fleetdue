# fleetdue: validação

QA de 23/12/2026, em macOS ARM64 com PHP 8.4.20, Node 24.15.0, Playwright 1.66.1 e axe 4.14.1, seguindo o README a partir de um clone limpo. Os critérios completos estão em [`objetivo.md`](objetivo.md).

**Resultado: 28 de 28 passaram.** Os 3 defeitos leves encontrados foram corrigidos (abaixo). O que ficou sem teste está no fim.

Esta é a terceira conferência do mesmo dia, refeita do zero sobre o commit `49b634f`: clone limpo, README seguido passo a passo, E2E, `conferir-repo.sh` e um roteiro à parte no navegador.

## Como repetir

```bash
composer setup
npx playwright install    # uma vez: Chromium, Firefox e WebKit
npx playwright test telas # só as telas, nos três motores
npm run e2e               # telas, regras e roteiro; portas 4580, 4581, 4584 e 4585 livres; precisa de ffmpeg
php artisan test
```

O E2E sobe o próprio `fleetdue:servir` com banco e `storage` temporários e apaga tudo no fim. Roda sem janela e regrava `site/midia/`.

## Prova da tarefa

| O que rodou | Onde | Resultado |
|---|---|---|
| `npm run e2e` | clone limpo | `6 passed (4.3m)` |
| `EXIGIR_MIDIA=1 bash bin/conferir-repo.sh` | cópia de `bin/preparar-publicacao.sh` | `524 passed (5464 assertions)` e `APROVADO` |
| o mesmo comando | esta pasta | `REPROVADO`, só no último passo, pelo histórico (D2); os passos anteriores passaram |

## Troca de nome

Conferida em 23/12/2026, depois da validação acima, com o nome, a marca e a página novos.

| O que rodou | Resultado |
|---|---|
| `composer check` | phpstan, pint e rector sem erro; `524 passed (5464 assertions)` |
| `npm run e2e` | `6 passed (4.3m)` |
| Prints de 22 telas do sistema, da página e do design system em 375, 768 e 1440 px, claro e escuro | sem rolagem lateral, sem requisição externa e axe sem violação; imagens olhadas, em `docs/evidencias/design/` |
| Prints e quadros do vídeo de `site/midia` | nenhum mostra o nome ou a marca anterior |

`git grep -i` do nome antigo ainda acha a palavra "locadora", só como a empresa que aluga carros. A lista está em [`decisoes.md`](decisoes.md), na seção "Nome novo".

## Telas em três motores

Conferida em 23/12/2026, depois da troca de nome, em macOS, sem janela. Cada caso abre uma tela ou estado e mede em 320, 375, 768, 1024, 1440 e 1920 px, nos dois temas, com e sem movimento reduzido: 24 medidas. O axe roda em 375 e 1440 px.

| O que rodou | Resultado |
|---|---|
| `npx playwright test telas --workers=2`, rodada completa em 24/12/2026, depois de todas as correções | `219 passed (12.6m)`, saída 0: 73 em cada motor, nenhum reprovado, repetido ou pulado |
| `npx playwright test regras roteiro`, com prints e vídeo regravados | `6 passed (4.6m)`, só no Chromium. Rodou antes da correção do nome do carro nos diálogos de manutenção e não foi repetido |
| `composer check` | `530 passed (5474 assertions)`, saída 0; phpstan, pint e rector sem erro |
| O caso do movimento com o CSS anterior à correção | reprovou nos três motores, com a etiqueta da legenda na lista |
| Cópia do projeto com três defeitos no CSS: nome sobre a placa, frase cortada e link de 12 px | os 3 casos rodados reprovaram, cada um pelo defeito certo |
| `E2E_PUBLICADA=1 npx playwright test telas -g "site "` | `18 passed (1.4m)` em 24/12/2026, contra a página publicada: 6 em cada motor. Antes do envio, a versão anterior reprovava nos 5 casos que havia |
| Job `telas` do CI, em Ubuntu, 24/12/2026 | `219 passed (13.1m)`. A primeira execução deu 217 de 219: o autoteste tinha um exemplo que só quebrava a palavra com a letra do Mac, e foi trocado por um que independe da fonte |

São 73 casos por motor: 57 telas e estados com dados cheios, 9 telas com o sistema vazio, 5 da página e do design system, 1 do movimento da etiqueta "Atrasada" e 1 autoteste da medida. As imagens de 320, 375, 768 e 1440 px, nos dois temas, foram olhadas em folhas; as páginas longas, em trechos. Parte delas está em `docs/evidencias/design/`.

A revisão independente achou o que segue. Os dois primeiros reprovaram antes da correção:

- A etiqueta "Atrasada" da legenda animava ao abrir a página, e a barra sumia e voltava de uma vez. O caso novo confere quem se mexe na abertura e mede o corte da barra em quatro instantes.
- "T-Cross" quebrava no hífen em Hoje, Disponibilidade e na ficha da reserva. A medida passou a cobrar marca e modelo, e os dados do teste têm 25 carros com esse nome. Remarcar e concluir manutenção também mostravam o nome solto; lá a cobrança é em `MaintenanceScreenTest.php`, porque a quebra só aparece em algumas larguras.
- Faltavam dois estados de `/settings/security`: "Confirme o código" e a verificação ligada, com os códigos abertos. Os dois passam, sem mudança na tela.

A medida ganhou duas exceções: nome de cliente que desceu para a linha escondida da barra, e movimento em diálogo fechado. No segundo caso o WebKit devolve o estilo antigo enquanto o diálogo está fechado; reaberto, ele vem sem movimento.

O que as telas mostraram e foi corrigido está em [`decisoes.md`](decisoes.md), na seção "Telas em três motores".

## Painel novo

Conferido em 26/12/2026, na branch `work/design`. Pedido: cada projeto com desenho próprio; o painel saiu da barra lateral. As decisões estão em [`decisoes.md`](decisoes.md), na seção "Painel novo". As telas rodaram só no GitHub Actions, em Ubuntu: nenhum navegador foi aberto no computador de trabalho.

| Etapa | Commit | Execução do CI | `composer check` em PHP 8.4 e 8.5 | `telas regras` em Chromium, Firefox e WebKit |
|---|---|---|---|---|
| 1. Esqueleto e prova | `8b80644` | [51880463184](https://github.com/edsuuu/fleetdue/actions/runs/51880463184) | `540 passed (5530 assertions)` | `230 passed (15.9m)` |
| 2. Design system | `747dcad` | [51886151057](https://github.com/edsuuu/fleetdue/actions/runs/51886151057) | `544 passed (5563 assertions)` | `230 passed (16.7m)` |
| 3. Outras telas e régua | `8a14e31` | [51897575893](https://github.com/edsuuu/fleetdue/actions/runs/51897575893) | `550 passed (5606 assertions)` | `240 passed (20.2m)` |
| 4. Página do projeto | `e0c3ee9` | [51902748809](https://github.com/edsuuu/fleetdue/actions/runs/51902748809) | `550 passed (5606 assertions)` | `243 passed (15.8m)` |
| 5. Fecho | `63c78e2` | [51908937536](https://github.com/edsuuu/fleetdue/actions/runs/51908937536) | `550 passed (5606 assertions)` | `243 passed (15.5m)` |
| 5. Última execução | `b4c8fa5` | [51913162378](https://github.com/edsuuu/fleetdue/actions/runs/51913162378) | `550 passed (5606 assertions)` | `243 passed (19.4m)` |

`work/design` entrou na `main` no commit `c3b8432`, com o mesmo resultado no CI ([51915946046](https://github.com/edsuuu/fleetdue/actions/runs/51915946046)), e a página nova foi publicada ([51915946068](https://github.com/edsuuu/fleetdue/actions/runs/51915946068)).

Depois de `63c78e2` nenhuma tela mudou: só `docs/` e os testes. Duas execuções da etapa 5 reprovaram. A [51906748505](https://github.com/edsuuu/fleetdue/actions/runs/51906748505) reprovou em 3 de 243: o espaço novo entre "A partir de" e "Diária (R$)" cortava o valor em 320 px, nos três motores. O campo voltou à largura que tinha. A [51911169074](https://github.com/edsuuu/fleetdue/actions/runs/51911169074), só com documentos novos, reprovou em 1 de 243, no Firefox: a placa sorteada `FIM8C75` também atendia pela busca do campo "Fim". Era defeito do teste, que agora procura o nome exato. O roteiro passou com essa correção na execução [51913161605](https://github.com/edsuuu/fleetdue/actions/runs/51913161605).

| O que mais rodou na etapa 5 | Resultado |
|---|---|
| `composer check`, no macOS com PHP 8.4 | `550 passed (5606 assertions)`; phpstan, pint e rector sem erro |
| Job `midia`, execução [51906299972](https://github.com/edsuuu/fleetdue/actions/runs/51906299972) | roteiro da reserva à devolução passou e regravou os oito prints e o vídeo de 69,6 s em `site/midia/`; as imagens e uma amostra de quadros do vídeo foram olhadas |
| `EXIGIR_MIDIA=1 bash bin/conferir-repo.sh`, num clone só da branch | `APROVADO`: links da página, instalação, `550 passed (5606 assertions)`, servidor, login até `/hoje` e histórico |
| O mesmo comando na pasta de trabalho, nas etapas 3 e 4 | `REPROVADO` só no último passo, como em D2: a pasta guarda um ramo local com o histórico antigo, que não foi enviado. O histórico de `main` e de `work/design` não tem caminho de máquina |

São 243 casos: 79 em cada motor, em 320, 375, 768, 1024, 1280, 1440 e 1920 px, nos dois temas, com e sem movimento reduzido; e os 6 de `regras`, só no Chromium. O alvo mínimo no toque subiu de 24 para 44 px.

### Revisão em cinza

Feita na etapa 5 por quem não escreveu as telas, sobre as fotos da execução 51902748809. A primeira dobra de `/hoje`, em 1440 x 900 e 375 x 667, foi convertida para cinza e posta ao lado do painel do `hallday`. As outras telas foram olhadas em 375, 1280 e 1920 px, em folhas, no tema claro; o escuro ficou com o teste de contraste.

| Pergunta | Resposta |
|---|---|
| Há barra lateral? | Não, em nenhuma tela |
| Em cinza, lembra o molde (barra lateral de 240 px, título, botão à direita, lista com borda)? | Não. Faixa de contadores no alto, carros nas linhas e dias nas colunas de borda a borda, detalhe embaixo |
| Em cinza, lembra o painel do `hallday`? | Não. Lá é um livro aberto, com o mês de um lado, a ficha do outro e abas na borda direita |
| Em cinza, o atraso ainda aparece? | Sim: contorno grosso, palavra "Atrasada" e barra até o fim da janela |
| Coluna estreita perdida? | Uma, corrigida: a lista de um contador com um item só ocupava 370 px numa tela de 1920 |
| Texto miúdo? | Não: 14 px em selo, dia e rótulo de coluna; 16 px no resto |
| Alvo pequeno? | Não: a medida cobra 44 px no toque |

Também corrigidos: botão "Buscar" fora da linha quando um campo mostra erro; título colado na linha do tempo e na tabela de carros livres; dois rótulos que se liam juntos no cadastro de tarifa em 375 px. O caso "painel" de `telas.spec.js` passou a medir a largura da lista de um item. **Aprovado**, com estas ressalvas, que não reprovam:

- Em 1920 px o e-mail do cliente fica sozinho na segunda linha, num terço do cartão, e corta endereço muito comprido.
- Na ficha da locação, modelo e categoria muito compridos quebram em cinco ou seis linhas ao lado da placa.
- Em 1024 px a lista de locações vira blocos e fica comprida.

`docs/evidencias/design/` tem 31 telas ou estados em 375 e 1440 px, nos dois temas, da execução 51908937536 (as outras larguras saem do artefato `telas` do CI), e a primeira dobra de `/hoje` em cor e em cinza. Pessoas, CPF, CNH, placas e e-mails das fotos são inventados pelo gerador de dados do projeto; os e-mails são de `example.com`, `example.org` ou `example.net`.

### Não testado no painel novo

- Celular de verdade: rolar os dias com o dedo e arrastar a régua.
- Safari de verdade (o teste usa o WebKit do Playwright), leitor de tela e zoom de 200%.
- Frota grande: a faixa lê as sete listas inteiras em toda tela só para contar. O teste usa 32 carros.
- Uma entrada travou uma vez no WebKit, na execução 51894820869. Não se repetiu em 80 repetições nem nas execuções seguintes, e a causa não foi provada. O CI guarda o que estava na tela quando um caso cai.

### Depende do dono

- Dizer se ficam os sete contadores. A ficha de desenho falava em cinco; os sete já existiam.

## Fora do E2E

Conferido no navegador com o servidor do README, na porta 4201, por um roteiro que não usa os testes do projeto:

- As 7 contagens de "Hoje" bateram com o SQL nas três leituras: no início, com carro na rua e depois da devolução. A linha do tempo em tabela tinha 8 linhas, e o banco, 8 ocupações.
- Duas abas reservando o mesmo carro ao mesmo tempo: uma criou, a outra recebeu "Veículo indisponível". Clique duplo em "Reservar" criou uma locação só.
- Reserva encostada na anterior aceita; um minuto antes, recusada. Três gravações direto pelo `sqlite3` deram `vehicle_period_conflict`. No fim, 0 sobreposições.
- Atendente fez retirada e devolução em 375 px, com fotos JPEG, PNG e WebP. Quilometragem menor que a do cadastro ou a da saída foi recusada com o motivo.
- Devolução em menos de um dia com 2 oitavos a menos: R$ 260,00 + R$ 110,00 = R$ 370,00, igual à soma das linhas. O contrato reaberto manteve o fim combinado.
- Diária do Econômico mudada para R$ 1.234,56: as locações existentes não mudaram, e a busca nova já usou o valor (1 dia e 3 horas = R$ 1.851,84).
- Reserva cancelada pela ficha: o mesmo período foi aceito em seguida.
- Multa foi de pendente a repassada e a quitada, e aparece no JSON exportado do cliente.
- Nome de cliente com 176 caracteres e um `<img onerror>` dentro: sem rolagem lateral em 375 px, e o script não rodou.
- 12 telas que o E2E não percorre por teclado, mais a confirmação de senha: Tab alcançou todos os controles, com foco visível.
- 17 telas abertas em 375, 768 e 1440 px, claro e escuro: nenhuma com rolagem lateral. Nas imagens olhadas, uma amostra de cada largura e tema, não há texto cortado nem sobreposição.
- Valores de produção do README no `.env`: `DemoSeeder` recusado, senha fraca recusada em `fleetdue:criar-gerente`, cookies com `secure`, depuração fora do ar. O proxy HTTPS foi só simulado pelo cabeçalho.
- Ctrl+C no `fleetdue:servir` encerra também o PHP filho.

## Critérios

| Nº | Critério | Estado | Comando | Saída observada |
|---|---|---|---|---|
| 1 | Clone limpo mais os três comandos do README chegam à tela "Hoje"; o README explica celular e produção | passou | `composer setup`, `db:seed --class=DemoSeeder`, `fleetdue:servir` num clone local; `bin/conferir-repo.sh`; `php artisan test tests/Feature/Setup/ServeLimitsTest.php` | setup e seed com código 0, login chegou em `/hoje`; 3 testes. Servidor usado nas portas 4200, 4201 e 4203, não na 8000. O clone do GitHub funcionou sem credencial em 26/12/2026, no commit `c3b8432`; os três comandos não foram refeitos a partir dele |
| 2 | Nenhum caminho grava duas locações sobrepostas no mesmo veículo | passou | `php artisan test tests/Feature/Scheduling` | 41 testes, com 8 processos e 1 vencedor. E2E: segunda reserva recusada; ao fim de `regras.spec.js`, 0 sobreposições no banco |
| 3 | Período semiaberto: uma começa no minuto em que a outra termina | passou | `php artisan test tests/Feature/Scheduling/NoOverlapTest.php` | 20 testes |
| 4 | Manutenção ocupa a agenda como uma locação | passou | `php artisan test tests/Feature/Scheduling tests/Feature/Maintenance`; `npm run e2e` | 41 + 28 testes. E2E: manutenção sobre reserva recusada; em data livre, carro fora da busca |
| 5 | No máximo uma locação em aberto por veículo; retirar carro que não voltou é recusado | passou | `php artisan test tests/Feature/Pickup`; `npm run e2e` | 22 testes. E2E: "carro ainda não voltou (locação nº 9)" |
| 6 | A busca lista só os livres no período inteiro; atrasado fica fora de qualquer período | passou | `php artisan test tests/Feature/Scheduling/OverdueTest.php tests/Feature/Availability`; `npm run e2e` | 5 + 20 testes. E2E: daqui a 30 dias, 6 de 7 carros, sem o atrasado |
| 7 | Linha do tempo de 14 dias bate com o banco | passou | `php artisan test tests/Feature/Availability/TimelineTest.php` | 7 testes. Print `site/midia/01-hoje.png` |
| 8 | Criar, mudar período, trocar veículo e cancelar, liberando na hora | passou | `php artisan test tests/Feature/Scheduling/RentalServiceTest.php tests/Feature/Rentals`; `npm run e2e` | 13 + 26 testes. E2E: período alterado, carro trocado e reserva cancelada pela ficha |
| 9 | Todo valor é inteiro em centavos, sem float | passou | `php artisan test tests/Unit/Domain/MoneyTest.php tests/Unit/ArchTest.php` | 32 + 3 testes |
| 10 | O estimado segue a regra do fechamento | passou | `php artisan test tests/Unit/Domain/RentalPricingTest.php` | 24 testes |
| 11 | Mudar a tarifa não muda locação já criada | passou | `php artisan test tests/Feature/Fleet/RateSnapshotTest.php` | 1 teste. No navegador, tarifa trocada e valores das locações intactos |
| 12 | Retirada exige CNH válida, fim futuro, km, combustível, checklist e 4 fotos | passou | `php artisan test tests/Feature/Pickup`; `npm run e2e` | 22 testes. E2E: com 3 fotos, "Envie ao menos 4 fotos do carro."; CNH vencida recusada com o motivo |
| 13 | Foto de até 8 MB, regravada sem EXIF, em pé, até 1600 px, fora de public; erro claro acima do limite | passou | `php artisan test tests/Feature/Inspections tests/Feature/Setup/ServeLimitsTest.php`; `npm run e2e` | 21 + 3 testes. E2E: 4 JPEG 4000x3000 (3,7; 4,6; 5,5; 7,9 MB) viram 1200x1600 e 1600x1200 sem EXIF; 8,25 MB aceita; 8,7 MB "A foto passa de 8 MB."; 10,9 MB "A foto não foi enviada..." |
| 14 | Contrato em página própria, imprime em A4 com os dados e a cláusula | passou | `php artisan test tests/Feature/Contract`; `npm run e2e` | 5 testes. PDF 595 x 842 pt, 2 folhas com 4 fotos, conferido na imagem. Impressão em papel não testada |
| 15 | Devolução exige km e um minuto; fechamento soma as linhas da tabela | passou | `php artisan test tests/Unit/Domain/RentalPricingTest.php tests/Feature/Return`; `npm run e2e` | 24 + 42 testes. E2E: 2 diárias, 3 horas extras, 220 km, 3 oitavos e avaria = R$ 999,00; devolução no mesmo minuto recusada |
| 16 | O período termina na devolução, km atualizado, fim combinado preservado | passou | `php artisan test tests/Feature/Return`; `npm run e2e` | 42 testes. E2E: `ends_at` antes do combinado, km do carro atualizado, contrato reaberto com o mesmo período |
| 17 | Atraso que alcança reserva ou manutenção exige decisão para cada uma | passou | `php artisan test tests/Feature/Return/LateReturnTest.php`; `npm run e2e` | 12 testes. E2E: sem decisão nada é gravado; com a troca de carro, fecha |
| 18 | Multa aponta locação e cliente pela placa e hora | passou | `php artisan test tests/Feature/Fines`; `npm run e2e` | 29 testes. E2E: durante o atraso, ligada à locação em aberto; dentro do contrato, ligada; fora, "Sem locação no momento" |
| 19 | Manutenção agendada, remarcada, concluída, cancelada; alerta de revisão | passou | `php artisan test tests/Feature/Maintenance`; `npm run e2e` | 28 testes. E2E: "A manutenção ainda não começou: cancele ou remarque." |
| 20 | "Hoje" com contagens iguais às do banco | passou | `php artisan test tests/Feature/Today`; `npm run e2e` | 6 testes. No navegador, as 7 contagens comparadas com SQL em três momentos |
| 21 | CPF e CNH cifrados, busca por CPF exato, repetido recusado | passou | `php artisan test tests/Feature/Privacy/EncryptionTest.php`; `npm run e2e` | 16 testes. E2E: coluna cifrada, 1 resultado na busca, repetido recusado |
| 22 | CPF mascarado, acesso registrado, nada em log, auditoria ou URL | passou | `php artisan test tests/Feature/Privacy/ExposureTest.php`; `npm run e2e` | 5 testes. E2E: lista mascarada, canal `lgpd` com registro, CPF e CNH em nenhum log nem URL |
| 23 | Exportar, anonimizar com recusa motivada, comando por tempo | passou | `php artisan test tests/Feature/Privacy/DataSubjectTest.php`; `npm run e2e` | 20 testes. E2E: JSON baixado, recusa "locação nº 13 em aberto", depois anonimizado sem sobra em `customers` e `audits`. `fleetdue:anonimizar-inativos` no clone: 0 anonimizados, sem erro |
| 24 | Visitante só vê o login; atendente não abre o que é do gerente | passou | `php artisan test tests/Feature/Rates/AccessTest.php tests/Feature/Users/AccessTest.php`; `npm run e2e` | 11 + 18 testes. E2E: 16 rotas vão para `/login`, `/register` 404, atendente recebe 403 em tarifas, usuários e logs |
| 25 | Teclado com foco visível, AA, movimento reduzido, axe sem grave, retirada e devolução em 375 px | passou | `php artisan test tests/Unit/DesignTokensTest.php`; `npm run e2e` | 28 testes. axe sem `serious` nem `critical` em 20 telas (1440 e 375 px, claro e escuro) e nos estados do roteiro; 0 s de animação com `reduce`; Tab alcança tudo em 6 telas no E2E e em outras 12 à parte, e faz uma reserva |
| 26 | Nenhuma requisição fora do próprio servidor | passou | `npm run e2e` | cerca de 1.490 requisições em `regras.spec.js` e 246 no roteiro, 0 externas, inclusive no visualizador de logs |
| 27 | Arquivos de comunidade, CI e comandos do CI passando | passou | `bash bin/conferir-repo.sh` | APROVADO na cópia de publicação (`composer check`: análise, estilo, 524 testes); nesta pasta reprova pelo histórico (D2). CI no GitHub: [51915946046](https://github.com/edsuuu/fleetdue/actions/runs/51915946046), com PHP 8.4 e 8.5 |
| 28 | `site/index.html` sem build, com prints e vídeo reais, sem link quebrado | passou | `EXIGIR_MIDIA=1 bash bin/conferir-repo.sh`; página aberta por `file://` | 8 imagens e vídeo carregam em 375, 768 e 1440 px, claro e escuro, sem rolagem lateral. Vídeo de 61,6 s, 1280x800, conferido quadro a quadro por amostra. Os links da página para o GitHub respondem 200, conferidos em 26/12/2026 |

## Defeitos corrigidos depois da conferência

### D1. A página prometia "uma página" de contrato e o PDF sai em duas folhas (leve)

A página do projeto agora diz "para imprimir em A4, rubricar e assinar", e cada folha leva rubricas e "Página X de Y" no rodapé. Conferido com `npx playwright test` (`6 passed`) e na imagem do PDF de 2 folhas, guardado em `docs/evidencias/contrato-a4.pdf`.

### D2. O histórico do Git tem caminho de máquina (resolvido em 23/12/2026)

54 commits do histórico antigo trazem o caminho pessoal em versões antigas de `docs/plano.md` e `docs/arquitetura.md`. `bin/conferir-repo.sh` só olhava a árvore atual; agora confere o histórico e reprova. Esse histórico não foi publicado: a `main` do GitHub começou em 23/12/2026 num commit só, `27a020c`, e em 26/12/2026 tem 22 commits, nenhum com caminho de máquina. O antigo ficou só no computador de trabalho, e por isso o script ainda reprova naquela pasta. Detalhes em [`decisoes.md`](decisoes.md), "Depende do dono".

### D3. "Recusado" saía sem a cor de erro na página do projeto (leve)

A página usava `notice-error`, classe que não existe; agora usa `notice-danger`, como o sistema. Conferido em 1440 e 375 px, claro e escuro.

## Observações

- Carro devolvido às 04:55:06 só entra numa busca que comece às 04:56. A devolução guarda os segundos, e o campo de data não. Dura menos de um minuto.
- A quilometragem aparece como `10.000` em Frota e Hoje, e como `10000` na vistoria, na ficha e no contrato.
- Em 375 px os prints de tela larga da página ficam pequenos; tocar neles abre a imagem inteira.

## Não testado

- Celular físico, câmera real, HEIC, e a vistoria pela rede local (`--host=0.0.0.0`).
- Safari de verdade (o teste usa o motor WebKit do Playwright), leitor de tela, zoom de 200% e impressão em papel.
- Windows. No Linux e no PHP 8.5, só o que o CI roda: `composer check` e `telas`.
- Produção: PHP-FPM, proxy HTTPS, `TRUSTED_PROXIES` e domínio real.
- Os três comandos do README a partir do clone do GitHub. O clone em si funciona.
