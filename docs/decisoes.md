# fleetdue: decisões tomadas sem consulta

> **Nota de 26/12/2026.** Cada entrada vale para a data dela. O que elas dizem não ter rodado por falta de publicação já rodou: o CI ([51915946046](https://github.com/edsuuu/fleetdue/actions/runs/51915946046)) e a página ([51915946068](https://github.com/edsuuu/fleetdue/actions/runs/51915946068)). O estado atual está em [validacao.md](validacao.md).

Registro do planejamento de 22/12/2026. Motivos técnicos estão em `arquitetura.md`.

## Produto

- "Da reserva à devolução" foi lido como ferramenta de balcão, usada por atendente e gerente. Portal do cliente fica fora da v1.
- Uma instalação é uma locadora com uma unidade.
- Reserva e contrato são a mesma locação em estados diferentes.
- "Multas" cobre duas coisas: multa de trânsito, ligada ao contrato pela data da infração, e o que se cobra na devolução (hora extra, km, combustível, avaria).
- Devolução cobra o tempo usado, antecipada ou atrasada. Não há multa fixa por atraso.
- Hora extra: tolerância de 60 minutos; depois, cada hora iniciada custa 1/6 da diária e a sexta vira diária. Os dois números são configuráveis.
- Sem recebimentos: o sistema calcula o devido e não registra pagamento.
- CNH validada por formato (11 dígitos), sem dígito verificador.
- Retenção padrão de 5 anos para anonimizar cliente inativo. É padrão configurável, não parecer jurídico.
- Licença MIT (SaaS, regra do programa).

## Conflitos entre regras

- `style-edsu` pede perguntar antes de criar migration e antes de teste unitário. O programa roda sem aprovação humana e cada critério precisa de comando de prova. Ficou assim: o esquema inteiro está em `arquitetura.md`, e fora dele só com registro aqui; os testes do plano são a prova dos critérios.
- `style-edsu` pede commit só com autorização na hora e sempre em branch. O programa manda commits locais pequenos a cada tarefa. O planejamento não criou repositório nem commitou. As tarefas commitam localmente, uma linha, sem coautoria de IA e sem push; a branch `main` local fica para o dono decidir antes de publicar.
- `style-edsu` pede um HTML com o checklist de testes. Entra em T9 como `docs/checklist-testes.html`.

## Template

- Aproveitado como base por cópia. Mudanças: SQLite no lugar de MySQL, versões sem `*`, `npm` no lugar de `pnpm`, seed de administrador com senha fixa removido, cadastro público e verificação de e-mail desligados, papéis `Gerente` e `Atendente`, `tmpDir` do PHPStan dentro do projeto, `composer check` sem comando que altera arquivo.
- O `.env` do template não foi lido nem copiado.

## Verificado no planejamento

- Ambiente: PHP 8.4.20 com `pdo_sqlite`, `gd`, `exif` e `intl`; Composer 2.9.7; Node 24.15.0; npm 11.12.1; `ffmpeg` instalado; Docker parado; sem `psql` nem `mysql`.
- Versões (Packagist e npm, 22/12/2026): Laravel 13.49.0, Livewire 4.4.13, Fortify 1.45.0, spatie/laravel-permission 8.6.5 (a série 7 parou em 7.4.2), owen-it/laravel-auditing 14.0.8, Pest 5.5.0 e 4.7.8, Tailwind 4.3.5, Vite 8.4.5, `@playwright/test` 1.66.1, `@axe-core/playwright` 4.14.1.
- Resolução: `composer update --dry-run` com o `composer.json` do template e as versões acima resolveu 162 pacotes com Pest 4.7.8 e PHPUnit 12.5.33. Com Pest 5.5 também resolve (PHPUnit 13.4.7). Nada foi instalado.
- Protótipo descartável da regra central (PDO, SQLite 3.54.1, 8 processos): resultado em `arquitetura.md`, seção "A regra central". Comando: `php -d zend.assertions=1 proto.php <arquivo.sqlite>`.
- Contraste dos tokens calculado por script (fórmula WCAG 2.x); valores na tabela de tokens.
- Archivo e IBM Plex Mono existem no Bunny Fonts (resposta 200 com `@font-face`).

## Não testado no planejamento

- Gatilhos, `transaction_mode` IMMEDIATE e casts cifrados por dentro do Laravel 13.
- Livewire 4 com envio de foto pela câmera do celular.
- Se o plugin de fontes do Vite serve as fontes localmente em tempo de execução.
- Testes do template em Laravel 13.49 e spatie 8.
- Playwright headless gravando vídeo nesta máquina.
- Impressão do contrato em impressora real.

## Revisão do plano (22/12/2026)

O plano foi reprovado com 11 pontos. Todos procedem e foram corrigidos em `objetivo.md`, `arquitetura.md` e `plano.md`. Nenhum ponto foi rejeitado. Em quatro deles a correção sugerida foi trocada por outra, com o motivo abaixo.

### Pontos e o que mudou

| Ponto | Mudança |
|---|---|
| Anonimizar deixava dados em `audits` | Todo campo pessoal de `Customer` fora da auditoria; teste com `audit.console` ligado procura os dados em `customers` e `audits` (T1, T4; critérios 22 e 23) |
| Foto falha no PHP padrão | `php artisan fleetdue:servir` sobe com os limites; uma foto por requisição; aviso na tela; fotos de tamanho real no E2E (T1, T6, T8, T9; critérios 1 e 13) |
| Carro atrasado aparece como livre | Ocupação vencida em `VehicleSchedule`, conferida dentro da transação (T1, T3, T5, T6; critério 6) |
| Multa durante atraso fica sem locação | Locação `open` cobre de `starts_at` em diante (T3; critério 18) |
| Período contratado some na devolução | Coluna `contracted_ends_at` e transição de estado pelo Eloquent, auditada (T1, T6, T7; critério 16) |
| Anonimizar com multa pendente; `fines` nascia em T3 | `fines` e `Fine` em T1; `CustomerPrivacy::blockers` na tela e no comando (T1, T4; critério 23) |
| Atraso sobre manutenção sem saída | A devolução lista toda ocupação atingida; manutenção é adiada para a devolução ou cancelada (T3, T7; critério 17) |
| `CHECK (starts_at < ends_at)` com erro bruto | Três recusas com mensagem, um teste cada (T3, T6, T7; critérios 12, 15 e 19) |
| Fotos dentro da transação | GD antes da transação; dentro dela só as linhas (T6, T7) |
| README não leva ao celular nem à produção | Seções "Vistoria pelo celular" e "Produção"; `.env.example` sem depuração (T1, T8; critério 1) |
| Prova do critério 24 dependia de tarefa paralela | Acesso a tarifas testado em `tests/Feature/Rates/AccessTest.php`, de T3 (critério 24) |

### Correções sugeridas que não foram adotadas

- **Apagar as linhas de `audits` do cliente ao anonimizar, ou esvaziar `old_values` e `new_values`.** Ficou a alternativa menor do próprio revisor: nenhum campo pessoal de `Customer` entra na auditoria. Motivo: o que nunca é gravado não precisa ser limpo, e não existe o caminho em que a limpeza é esquecida ou falha no meio. Custo aceito: a trilha do cliente diz quem alterou e quando, sem o valor de antes e de depois.
- **Script do Composer com `php -d ... artisan serve` e `post_max_size=130M`.** `artisan serve` sobe um processo filho com `php_binary()` e não repassa `-d` (lido em `ServeCommand::serverCommand`, Laravel 13.8.0). Ficou um comando próprio, `fleetdue:servir`, que estende o `serve` e acrescenta os três `-d`; mantém `--host` e `--port`. Como cada foto sobe numa requisição própria, `post_max_size` é 12M, não 130M.
- **Duas colunas, `contracted_starts_at` e `contracted_ends_at`.** Ficou só `contracted_ends_at`. O início do contrato é o momento da retirada, que é o `starts_at`, e ele não muda depois dela. Uma segunda coluna guardaria o mesmo valor.
- **Manter o `UPDATE ... WHERE status = ?` e registrar a transição na auditoria à parte.** A transição passou a ser gravada pelo modelo Eloquent, dentro da transação `IMMEDIATE` e depois de reler o estado. A auditoria registra sozinha o `status`, o `starts_at` e o `ends_at` de antes e de depois. Sai o `UPDATE ... WHERE status = ?` pelo query builder, que era a causa do problema.

### Decisões novas

- Ocupação vencida bloqueia o veículo para qualquer período, mesmo distante. Motivo: a volta é desconhecida. Consequência: sem prorrogação de contrato em aberto na v1; entrou em "Fora da v1" e nos limites conhecidos.
- A regra da ocupação vencida fica no serviço, não no gatilho: depende de "agora" no fuso da locadora.
- As decisões sobre ocupações atingidas pelo atraso são aplicadas na mesma transação do fechamento. Em passos separados, a manutenção remarcada para "agora" ficaria segundos dentro do período que o fechamento grava, e a regra da ocupação vencida impediria remarcar no mesmo veículo antes de fechar.
- Reserva retirada depois do fim previsto pede novo fim na tela de retirada, em vez de ser cancelada e refeita.
- Manutenção concluída depois do fim previsto mantém `ends_at`; `completed_at` guarda o momento real. Concluir não estica o período e não pode conflitar com reserva.
- Cancelar manutenção apaga a linha pelo modelo; o histórico fica na auditoria.
- `.env.example` sai com `APP_DEBUG=false` e `DEBUGBAR_ENABLED=false`. Quem instala para usar não fica exposto na rede local; quem desenvolve liga.
- `SESSION_SECURE_COOKIE` fica sem valor no `.env.example`: o cookie é `secure` quando a requisição é HTTPS, e o uso por HTTP na rede local continua funcionando.
- Novo item de configuração `max_photo_megapixels` (50), que antes era número solto no texto.
- `DemoSeeder` ganha uma locação em aberto vencida (em T7), para o painel e para o roteiro E2E.
- T7 passou de sonnet para opus: o fechamento agora aplica as decisões do atraso e fecha numa transação só, que é o segundo ponto mais delicado depois da agenda. Continuam 9 tarefas.

### Verificado na revisão

- PHP 8.4.20 desta máquina: `upload_max_filesize` 2M, `post_max_size` 8M, `memory_limit` 128M.
- Servidor embutido em `127.0.0.1:4209`, com roteador que usa `getcwd()` como o do Laravel. Sem ajuste: arquivo de 3 MB e de 8,3 MB voltaram com erro 1 (`UPLOAD_ERR_INI_SIZE`). Com `php -d upload_max_filesize=10M -d post_max_size=12M -d memory_limit=512M -S ...`: os dois chegaram inteiros, erro 0.
- `ServeCommand::serverCommand` (Laravel 13.8.0, em outro projeto desta máquina) monta `[php_binary(), '-S', host:porta, server.php]`, sem repassar opções do processo pai.
- Livewire 4.3.0: `uploadMultiple` faz `formData.append("files[]", ...)` para todos os arquivos num só POST; `upload` manda um.
- owen-it/laravel-auditing 14.0.3: a auditoria nasce de `static::observe(AuditableObserver::class)`, ou seja, de evento do modelo; `audit.console` é `false` por padrão e `isAuditingEnabled()` devolve falso em console sem ele.
- GD 2.3.3 (libgd do sistema), decodificar + reduzir para 1600 px + girar + regravar, com JPEG de ruído, mais pesado que foto real: 12 MP (14 MB) em 0,17 s e 94 MB de memória residente; 48 MP (56 MB) em 0,58 s e 242 MB. Doze fotos de 48 MP dariam cerca de 7 s, acima do `busy_timeout` de 5 s: por isso o GD sai da transação. Nesta build a memória do GD não conta no `memory_limit` (o pico visto pelo PHP foi 2 MB).

### Não testado na revisão

- `fleetdue:servir` estendendo `ServeCommand` no Laravel 13.49. T1 prova com `ServeLimitsTest`.
- Lista `#[Locked]` de envios do Livewire recebendo uma foto por vez.
- `memory_limit` de 512M em PHP com GD embutido, onde a memória da imagem conta no limite.
- PHP-FPM, proxy HTTPS e `TRUSTED_PROXIES` com a URL assinada de envio do Livewire.
- As versões lidas (Laravel 13.8.0, Livewire 4.3.0, auditing 14.0.3) são as instaladas em outro projeto desta máquina, não as fixadas no plano (13.49.0, 4.4.13, 14.0.8).


## T1

### Segurança do template

- Três telas do template gravavam por componente Livewire próprio e pulavam o Fortify. O login não tinha limite de tentativas e ignorava a verificação em duas etapas; a redefinição de senha trocava a senha de qualquer e-mail sem conferir o token. Login, segunda etapa e redefinição agora são formulários comuns que postam nas rotas do Fortify. Os componentes saíram.
- `User` deixava o hash da senha e os segredos da segunda etapa entrarem em `audits`. Entraram em `$auditExclude`.
- Saíram a exclusão da própria conta (quebraria `rentals.created_by` e deixaria a locadora sem gerente), o cadastro público e a verificação de e-mail, com a coluna `email_verified_at`.
- O disco privado não serve mais arquivo por URL (`serve` desligado) e avisa quando a gravação falha (`throw` ligado).
- O visualizador de logs lista só os logs do projeto. O template também listava os do Homebrew e do sistema.

### Banco e agenda

- `rentals`, `maintenances` e `rate_tiers` nascem em SQL cru, porque o Blueprint não escreve `CHECK`. Efeito: `Schema::table()->change()` nessas tabelas recria a tabela sem os `CHECK` e os gatilhos. Coluna nova não tem esse problema. O Larastan não lê SQL cru, então os três modelos declaram as colunas em `@property`.
- Além do plano: `CHECK` nos estados e nos valores não negativos, e formato canônico também em `contracted_ends_at` e `completed_at`.
- A regra da ocupação vencida ficou nos escopos `occupying` de `Rental` e `Maintenance`, usados por `VehicleSchedule::conflicts`. A busca de T5 pode usar os mesmos escopos com `whereDoesntHave`, sem uma consulta por veículo.
- `VehicleSchedule::write` registra no canal `operacao` qualquer outra falha do banco e devolve `OperationRefusedException` com texto para a tela. As telas só tratam as duas exceções do projeto.
- Trocar o veículo mantém a tarifa copiada, mesmo quando a categoria muda. O preço combinado não muda depois; se o cliente quer outra categoria pelo preço dela, cancela e reserva de novo.
- `reserve` recusa veículo inativo, cliente anonimizado e categoria sem tarifa de 1 dia. A tela recusa início antes de hoje e fim que já passou.
- `RentalStatus` e `FineStatus` são enums em `app/Domain`, com o texto da tela.

### Correções da revisão de T1

- `VehicleSchedule::write` captura `PDOException`, não só `QueryException`: o `BEGIN IMMEDIATE` do Laravel roda por `PDO::exec` e lança a exceção pura quando o banco fica preso além do `busy_timeout`.
- A sessão saiu do SQLite para arquivo (`SESSION_DRIVER=file`). Com ela no mesmo banco, a mensagem "tente de novo" ainda virava erro 500 na hora de gravar a sessão, no fim da requisição. A tabela `sessions` continua na migração para quem precisar do driver `database`.
- O cache continua no banco. Entrar no sistema com o banco preso por mais de 5 s ainda pode dar erro, porque o limite de tentativas grava no cache.
- E-mail de usuário só é aceito em minúsculas, no perfil e em `fleetdue:criar-gerente`. O Fortify converte o que a pessoa digita no login, e o SQLite diferencia maiúsculas. Não há conversão automática no modelo: sem a regra na validação, a checagem de e-mail repetido compararia o texto errado e o banco recusaria depois, com erro 500. O pedido de redefinição converte para minúsculas antes de procurar.

### Configuração

- `TRUSTED_PROXIES` é lido em `config/trustedproxy.php`, que o Laravel já consulta, e não em `bootstrap/app.php`: `env()` fora de `config/` devolve nulo com `config:cache`.
- Dependências do template que saíram por falta de uso: `laravel/sail`, `laravel/pail`, `laravel/pao`, `lucascudo/laravel-pt-br-localization` (os textos já estão em `lang/`), `autoprefixer`, `concurrently` e binários de Linux fixados à mão. Saíram também a tabela `jobs` e o script `composer dev`.
- `composer setup` só gera `APP_KEY` quando o `.env` não tem uma. Rodar de novo com a chave trocada tornaria CPF e CNH ilegíveis.
- PHPStan no nível máximo cobre `app`, `bootstrap/app.php`, `config`, `database`, `public` e `routes`. `tests` ficou de fora: o `$this` do Pest é resolvido em execução e o nível máximo acusava centenas de falsos positivos. Pint e Rector cobrem os testes.
- Regras do Rector desligadas: as que trocam `if`/`throw` por `throw_if` (levaria o framework para `app/Domain`), as que renomeiam `$exception` e as que trocam a assinatura do comando por atributo. A configuração do template usava métodos e regras que não existem no Rector 2.9.4.

### Para as próximas tarefas

- As telas de `settings` e `auth` ainda usam o visual e parte dos textos em inglês do template. Ficam com T2.
- `.github/workflows` ainda é o do template. Fica com T8.

## T2

### Visual

- Os tokens usam `light-dark()` e `color-scheme`: cada cor é declarada uma vez para os dois temas. O tema escolhido vai em `data-theme` no `<html>`; sem ele vale o do sistema. O build do Tailwind traduz `light-dark()` para variáveis, e foi esse build que foi aberto no navegador.
- Os componentes são CSS puro em `site/components.css`, usado pelo app e por `site/design-system.html`. O plano citava só `tokens.css` e `app.css`; com as classes num arquivo só, o design system não tem como divergir do app. O Tailwind fica para arranjo na Blade, e a paleta padrão dele foi removida.
- Tokens além da tabela da arquitetura: `on-signal`, `on-danger`, os quatro da placa (igual nos dois temas, por ser um objeto físico) e `scrim`. Todos os pares de texto entraram no teste de contraste.
- Fontes em `site/fonts`, só o subconjunto latino, que cobre o português. O plugin de fontes do Bunny saiu do `vite.config.js`: o build deixou de buscar fonte na rede.
- A tabela vira blocos pela largura dela (menos de 832 px), não pela da janela. Em 768 px as oito colunas esmagavam o nome e cortavam o estado.
- `x-timeline` e a grade de fotos ficam com T5 e T6, como no plano.

### Menu e telas

- O menu tem três grupos (Balcão, Pátio, Gerência). Cada item só aparece se a rota existe; Tarifas e Usuários, só para quem tem a permissão. A lista está em `App\View\Components\Sidebar`: T3, T4 e T5 não precisam editar o menu, basta usar os nomes de rota da arquitetura.
- O leiaute padrão virou o de entrada (cartão centralizado). O leiaute com barra no topo, sem uso, saiu.
- Os textos das telas do template passaram a português direto na Blade. Duas mensagens do Fortify sobre código de duas etapas só podem ser traduzidas em `lang/pt_BR.json`, que ganhou essas duas linhas, apesar de o plano pedir para não editar `lang/`.
- Páginas de erro (403, 404, 419, 429, 500, 503) usam o visual do app, por `resources/views/errors/minimal.blade.php`.
- Falha de rede ou erro 500 num pedido do Livewire mostra um aviso fixo na tela, em vez de nada ou da página de erro crua num quadro.

### Defeitos do template corrigidos no caminho

- O tema escolhido se perdia ao navegar sem recarregar, porque o `wire:navigate` troca os atributos do `<html>`.
- A aba marcada em Configurações sumia depois de qualquer pedido do Livewire.
- No celular, o menu fechado continuava alcançável pelo Tab.
- O botão de mostrar senha não era alcançável pelo teclado.
- O quadro de duas etapas não prendia o foco; agora é o `<dialog>` nativo.

### Como as telas foram conferidas

Chrome sem janela, dirigido por script temporário fora do repositório, contra `fleetdue:servir` em `127.0.0.1:4200` com banco temporário de demonstração: 375, 768 e 1440 px, claro e escuro, com axe-core 4.14.1. O roteiro E2E versionado continua sendo de T9.

### Branco neutro no lugar do creme

- Pedido do dono ("Padrão de design", linha `fleetdue`): placa azul e amarelo de sinalização sobre branco neutro. No tema claro, `paper` passou de `#f4f3ef` para `#f7f7f7`, `line` de `#d8dad5` para `#dadada` e `closed-bg` de `#e6e7e3` para `#e7e7e7`. Os três são cinza puro, e `DesignTokensTest` cobra isso.
- `paper` não virou `#ffffff` para o cartão e a tabela continuarem separados do fundo sem depender só da borda.
- O tema escuro não mudou.


## T3

### Regras que o plano não fechava

- Sem permissão nova para a frota: o critério 24 restringe tarifas, não veículos, e T1 não definiu gate de frota. Atendente cadastra, edita e desativa veículo.
- Carro com reserva ou locação em aberto não é desativado: a reserva ficaria sem carro. A tela lista as locações a cancelar ou a trocar de veículo. Manutenção marcada não impede.
- Categoria não é apagada. Nome errado se corrige editando.
- Multa com locação vai de pendente a repassada e a quitada. Sem locação não há a quem repassar, e a locadora quita direto. Nenhum estado volta.
- Multa pendente pode ser excluída, para desfazer erro de digitação; o registro fica na auditoria. Sem isso, um lançamento errado travaria a anonimização do cliente.
- Manutenção concluída não é remarcada nem cancelada, para o custo não sumir. A quilometragem informada não pode ser menor que a do carro, e passa a ser a dele.
- Concluir não muda a próxima revisão: o alerta só sai quando ela é atualizada em Frota, e a tela de manutenções avisa.
- Agendar aceita início no passado (carro que já está na oficina), desde que o fim ainda não tenha passado.

### Código

- Tarifas, frota e multas gravam por `VehicleSchedule::write`: mesma transação IMMEDIATE, mesmo log e mesma mensagem quando o banco falha.
- A permissão de tarifas é conferida no `boot()` do componente, que roda em todo pedido, e não ação por ação. A rota também leva `can:manage-rates`.
- Além dos arquivos do plano: `app/Rules/MoneyRule.php`, `resources/views/components/dialog.blade.php` e, no teste de T2, o caso do menu, que supunha não existir rota de frota.
- `Fine` declara as colunas em `@property`: o Larastan lia `status` e as datas como texto.

### Para as próximas tarefas

- T5: `Vehicle::query()->serviceDue()` é a lista de revisões vencidas do painel.
- T7: `MaintenanceService::reschedule` chama `ensureFree`, que enxerga como ocupada a locação atrasada que está sendo fechada. O fechamento vai precisar passar essa exceção.

### Como as telas foram conferidas

Chrome sem janela, por script temporário fora do repositório, contra `fleetdue:servir` em `127.0.0.1:4200` com banco temporário de demonstração: cadastro, edição, conflito, conclusão, repasse e exclusão pela tela, abrir e fechar o quadro pelo teclado, e prints em 375, 768 e 1440 px, claro e escuro. Sem requisição externa nem erro no console. axe-core não foi rodado nestas telas.

### Correções da revisão

- Quadro de edição de veículo e de categoria: se o registro mudou depois de aberto, nada é gravado e a tela pede para abrir de novo. A comparação é pelos valores lidos, não pelo `updated_at`, que só tem precisão de um segundo. Gravar só os campos alterados ainda deixaria um km digitado sobre valor velho desfazer o da oficina.
- Frota, multas e manutenções: se a página atual esvazia, a tela volta para a última que existe.
- Remarcar manutenção continua gravando o período que está no quadro, mesmo que outra pessoa tenha remarcado no meio: os dois campos estão à vista e são o que a pessoa decidiu gravar.

## T4

### Fora do plano, com motivo

- Coluna `users.deactivated_at`, que não estava na tabela de dados da arquitetura: sem ela não há como desativar uma conta sem apagar a pessoa do histórico.
- Conta desativada é escondida num lugar só, o provedor de usuários (`active-users`). Isso cobre login, sessão aberta, "lembrar de mim" e redefinição de senha. Quem tem duas etapas ligada e é desativado ainda vê o pedido do código, mas não entra.
- `authenticateSessions()` ligado: trocar ou redefinir a senha derruba as outras sessões da conta.
- `phpunit.xml` com `memory_limit` de 512M: a suíte roda num processo só e estourava os 128 MB padrão.
- `site/components.css`: o rótulo da tabela em blocos deixou de encolher. Um e-mail longo quebrava "E-mail" em três linhas.
- Além dos arquivos do plano: a migração acima, `config/auth.php`, `AppServiceProvider`, `bootstrap/app.php` e `#[SensitiveParameter]` nas funções que recebem CPF, para ele não aparecer em pilha de erro.
- Rota `customers.create` (`/clientes/novo`). Cadastro e ficha são o mesmo componente.

### Cliente e LGPD

- O atendente cadastra, edita e abre a ficha, com registro em `lgpd`. Só exportar e anonimizar pedem o gerente.
- CPF é obrigatório; o resto pode ficar para antes da retirada.
- Busca só com número e pontuação é tratada como CPF e compara `cpf_hash`. CPF pela metade não acha ninguém.
- O registro em `lgpd` é gravado antes de entregar ou apagar. Se não der para registrar, a operação não acontece.
- "Sem locação há N anos": nenhuma locação, nem cancelada, terminando depois do corte, e cadastro sem alteração desde então. Na dúvida o comando guarda, porque apagar não tem volta.
- O comando reconfere essa regra cliente a cliente, na mesma transação que apaga. A lista é lida em lotes, e quem foi atualizado ou alugou durante a execução é pulado.
- O comando roda sem auditoria de modelo (padrão do pacote no terminal); quem registra é o canal `lgpd`, com `origin: comando`.
- A exportação sai com chaves em português, porque quem lê é o titular. Vistorias e fotos entram quando T6 as criar.

### Usuários

- O gerente cria, desativa, reativa e redefine a senha dos outros. A própria senha se troca em Configurações, que pede a atual. Ninguém desativa a própria conta.
- Trocar o papel de uma conta ficou de fora: desativa e cria outra.

### Como as telas foram conferidas

Chrome sem janela, por script temporário fora do repositório, contra `fleetdue:servir` em `127.0.0.1:4205` com banco temporário: vazio, lista paginada, busca sem resultado, ficha, erro de campo, recusa por multa pendente, ficha anonimizada e usuários, em 375, 768 e 1440 px (claro e escuro nas telas principais). Sem rolagem horizontal, erro no console nem requisição externa. A troca da própria senha manteve a sessão. axe-core, leitor de tela, Safari, Firefox e celular físico não foram testados.

### Limites conhecidos

- Anonimizar limpa as linhas do banco. Cópias de segurança antigas e páginas ainda não reaproveitadas do arquivo SQLite podem guardar o valor anterior.
- Multa que chega depois de o cliente ser anonimizado aponta a locação, mas não identifica mais o condutor. O prazo padrão de 5 anos cobre isso; a anonimização manual logo após a devolução, não.

## T5

### Painel "Hoje"

- As quatro listas de locação não se repetem: retiradas são as reservas que começam hoje (com "horário já passou" quando é o caso), não retiradas as que começaram antes de hoje, devoluções as locações na rua que voltam até o fim do dia e atrasadas as que já passaram do fim.
- Em manutenção: não concluída e já iniciada. Revisões vencidas usam a mesma consulta da frota. Multas pendentes saem por vencimento.
- A linha do tempo aparece no painel com 8 veículos por página, logo abaixo dos números, porque ela é a imagem principal do produto. Em Disponibilidade são 20 por página.

### Linha do tempo

- CSS grid com uma coluna por hora, renderizado no servidor, sem biblioteca. Barras que se cruzam (atrasado em cima da reserva seguinte) vão para uma segunda faixa.
- Ocupação vencida vai até o fim da janela: "Atrasada" para locação, "Oficina atrasada" para manutenção.
- O estado nunca depende só da cor: barra larga mostra o nome do estado, estreita mostra a inicial, e a legenda explica. O nome do cliente só entra quando cabe inteiro.
- O nome acessível da barra começa pelo texto visível (WCAG 2.5.3). "Ver em tabela" é um `details` nativo com os mesmos dados e os períodos livres.
- Carro inativo só aparece se ainda tiver ocupação na janela.

### Disponibilidade e ficha

- O plano manda a busca usar `VehicleSchedule::conflicts`. Chamar isso carro a carro seria uma consulta por veículo, então `VehicleSchedule::available` faz uma só, com os mesmos escopos `occupying` de `conflicts`. Um teste compara as duas numa carga aleatória.
- O botão "Reservar" abre "Nova reserva" com veículo e período preenchidos pelo endereço; o serviço confere tudo de novo ao gravar.
- Alterar período confere, dentro da transação de escrita, se outra pessoa mudou o período desde que o quadro abriu.
- O início pode continuar no passado se não for alterado, para estender uma reserva cujo cliente ainda não chegou.
- A troca oferece só os livres no período inteiro, primeiro os da mesma categoria, e não muda o valor combinado.
- `config/fortify.php` ficou como estava (`/`): a raiz redireciona para `/hoje`, então o login chega lá sem um segundo endereço para manter.
- `DemoSeeder` ganhou uma retirada para hoje.

### Como as telas foram conferidas

Chrome sem janela, por script temporário fora do repositório, contra `fleetdue:servir` em `127.0.0.1:4206` com banco temporário: painel vazio e cheio, frota paginada, busca, atalho para reservar, ficha, conflito, erro de data, alteração, troca, cancelamento, teclado até a barra e até as listas, movimento reduzido, em 375, 768 e 1440 px (claro e escuro em Hoje, Disponibilidade, ficha e design system). axe-core 4.14.1 sem violação em Hoje, Disponibilidade, ficha, lista de locações e design system. Sem rolagem horizontal, erro no console nem requisição externa no app.

Não testados: Safari, Firefox, leitor de tela de verdade, celular físico e zoom de 200%.

### Limites conhecidos

- Em 375 px cada dia tem cerca de 20 px: a linha do tempo mostra a forma da ocupação e a inicial; o detalhe está na ficha, ao tocar na barra, e em "Ver em tabela". Barras de poucas horas ficam menores que o alvo de toque de 44 px.
- A linha do tempo não atualiza sozinha; recarregar a página traz o estado novo.

## T6

### Retirada

- O fim novo só vale quando o previsto já passou. Fora disso, mudar o período continua sendo na ficha.
- O valor previsto é recalculado na retirada (início passa a ser agora), com a tarifa copiada na reserva.
- A CNH precisa de número e validade, e vale até o fim do próprio dia do vencimento.
- A quilometragem não pode ser menor que a do veículo (ou a da vistoria de retirada, para a devolução).
- A retirada confere período, CNH e ocupação antes de regravar as fotos, para não gastar GD numa recusa certa. A conferência que vale é a de dentro da transação.
- Vistoria e fotos não entram em `audits`: não são editadas, e a locação auditada registra quem retirou e quando.
- Itens do checklist: estepe, macaco e chave de roda, triângulo, documento e tapetes.

### Fotos

- Só a orientação EXIF de JPEG é lida. WebP e PNG com orientação no metadado saem como estão; celular fotografa em JPEG.
- `Pickup\Form` sobrescreve `_uploadErrored` do Livewire só para trocar a mensagem e registrar no log.
- Legenda de foto fica na grade da tela; no contrato o texto alternativo é "Foto N da vistoria", para não repetir a legenda ao leitor de tela.

### Retenção

- O comando apaga fotos e observações das vistorias de quem anonimiza, como manda o critério 23. A anonimização pela tela não apaga: são a prova de avaria dos contratos antigos.
- Para essas fotos não ficarem para sempre, o mesmo comando apaga depois as de quem foi anonimizado pela tela, passado o mesmo prazo sem locação.
- A exportação do titular lista vistorias e legendas, sem os arquivos das imagens.

### Contrato

- É uma página própria, sempre clara, impressa pelo navegador em A4. Sem biblioteca de PDF.
- As cláusulas são um modelo sem revisão jurídica.
- O contrato tem quantas folhas precisar. Com 4 fotos, o mínimo da retirada, dá duas; apertar tudo numa só deixaria a letra miúda e quebraria na quinta foto. Mudou o texto da página do projeto, que prometia uma, e cada folha ganhou rodapé com rubricas e "Página X de Y", por CSS (`@page contract`).

### Arquivos além dos do plano

- `ContractController`, `InspectionKind`, o trait `ListsFreeVehicles` (a troca de veículo agora é usada pela ficha e pela retirada), duas factories e o botão na ficha em `Rentals\Show`.
- A grade de fotos e o checklist ficam em `site/components.css`, com exemplo no design system.

### Como foi conferido

Chrome sem janela, por script temporário fora do repositório, contra `fleetdue:servir` em `127.0.0.1:4207` com banco e `storage` temporários: retirada vazia, erros, envio de fotos de 5 a 8 MB, progresso, recusa de 9 MB pela aplicação e de 11 MB pelo PHP, contrato, PDF em A4, troca de carro e reserva atrasada, em 375, 768 e 1440 px. axe-core 4.14.1 sem violação e sem rolagem horizontal. O PDF está em `docs/evidencias/contrato-a4.pdf`; as fotos nele são desenhos ou ruído gerado.

Não testados: celular físico e câmera real, HEIC, Safari, Firefox, leitor de tela, impressão em papel, PHP-FPM.

## T7

### Fechamento

- `rental_charges` não entra em `audits`: a linha nasce uma vez, no fechamento, e não é editada. A transição da locação, com o fim de antes e o de depois, é auditada.
- O km do carro passa a ser o da devolução.
- Multas aparecem na ficha, fora do total: chegam semanas depois e têm acompanhamento próprio.
- A tela mostra a prévia do valor com a mesma conta do fechamento. Vale o que `close` calcular na hora de gravar.

### Atraso sobre outra ocupação

- As reservas saem primeiro, depois as manutenções canceladas e por fim as adiadas.
- Várias manutenções adiadas ficam em cadeia: a primeira começa na devolução e cada uma emenda na anterior, com a duração que tinha. Começar todas juntas criaria sobreposição entre elas.
- Se a manutenção adiada bate numa reserva futura, a devolução inteira é recusada. O atendente cancela a manutenção ou resolve a reserva na ficha dela.
- Decisão sobre ocupação que outra pessoa já resolveu é ignorada. Ocupação nova sem decisão recusa o fechamento e aparece na tela.
- `VehicleSchedule::reachedBy` lista as atingidas, em vez de `conflicts`: `conflicts` também devolve a manutenção vencida e não concluída que terminou antes da retirada, e essa não impede a devolução.
- Concluir manutenção com o carro na rua, no mesmo período, passa a ser recusado. Manutenção concluída não se adia nem se cancela, e o carro ficaria sem como ser devolvido.

### Vistoria

- O preenchimento da vistoria saiu de `Pickup\Form` para o trait `FillsInspection` e a Blade `livewire/inspections/fields`, usados pelas duas telas.
- Quilometragem e combustível vão ao servidor ao sair do campo, por causa da prévia. O erro de um campo some quando ele é corrigido.
- Até 20 avarias por devolução, cada uma com descrição e valor maior que zero.
- A ficha mostra as duas vistorias lado a lado, com as fotos.

### Privacidade e demonstração

- A exportação do titular inclui os lançamentos de cada locação.
- `ClosedRentalsSeeder` passa pelos serviços reais, com o relógio parado em cada data: três locações encerradas (uma ligada à multa de demonstração) e uma atrasada sobre a reserva seguinte. As vistorias dele não têm fotos.

### Como foi conferido

Chrome sem janela, por script temporário fora do repositório, em `127.0.0.1:4204`, com banco e `storage` temporários: devolução vazia, com erros e preenchida com quatro fotos de 3000 x 2250 e uma avaria; fechamento com troca da reserva; fechamento com reserva trocada e manutenção adiada; ficha antes e depois. Telas em 375, 768 e 1440 px, claro e escuro, sem rolagem horizontal, sem erro no console e sem requisição externa. O Tab chega a todos os controles.

`fleetdue:servir` não repassa ao processo filho variáveis de ambiente do shell, como `LARAVEL_STORAGE_PATH`. Para usar um `storage` temporário, o servidor embutido do PHP foi chamado direto.

Não testados: axe-core nestas telas, celular físico, câmera real, Safari, Firefox, leitor de tela.

## T8

### Página

- A primeira dobra é a própria linha do tempo do produto, com as classes de `site/components.css`, e três pedidos de reserva que a pessoa escolhe: cruzado (recusado), encostado (aceito) e carro que não voltou (recusado). É rádio e CSS (`:has`), sem JavaScript. As mensagens de recusa são as do sistema.
- Archivo continua como fonte de título: já é do projeto, OFL e está no repositório.
- Enquanto T9 não grava a mídia, a imagem ou o vídeo ausente some (`onerror`) e o texto da seção fica. Sem JavaScript aparece o texto alternativo.
- O valor de exemplo (R$ 795,00) é um dos casos de `RentalPricingTest`.

### Repositório e CI

- O CI roda `composer setup` e `composer check`; o `setup` já faz `npm ci` e `npm run build`. Ações fixadas por SHA. `lint.yml` e `tests.yml` do template saíram.
- O Pages envia e publica em jobs separados, como pede o programa.
- O código de conduta é um texto próprio e curto. Conduta e segurança usam o relato privado do GitHub, para não pôr e-mail em arquivo.
- `bin/conferir-repo.sh` clona o que está commitado, e além do plano faz o login com a conta de demonstração e reprova caminho `/Users` em arquivo versionado.
- Os caminhos de máquina em `docs/plano.md` e `docs/arquitetura.md` viraram caminhos relativos.

### Depende do dono

- **Feito:** publicar em `edsuuu/fleetdue`, ligar o GitHub Pages (origem "GitHub Actions") e o relato privado de vulnerabilidade. O CI ([51915946046](https://github.com/edsuuu/fleetdue/actions/runs/51915946046)) e a página ([51915946068](https://github.com/edsuuu/fleetdue/actions/runs/51915946068)) passam. Sem o relato privado, o contato de `SECURITY.md` e `CODE_OF_CONDUCT.md` não existe.
- **Feito em 23/12/2026:** publicar sem o histórico antigo, que tem caminhos de máquina em versões antigas de `docs/plano.md` e `docs/arquitetura.md`. A árvore dele foi para um commit só, `27a020c`, o primeiro da `main` publicada, e o desenvolvimento seguiu dela. Em 26/12/2026 a `main` tem 22 commits, nenhum com caminho de máquina.
- **Não rodar `bin/preparar-publicacao.sh` para enviar de novo.** Ele cria um repositório sem parentesco com a `main` publicada: o push seria recusado e, forçado, apagaria os commits que estão lá. Mudança nova entra por branch e pull request.
- O histórico antigo ficou só no computador de trabalho, no ramo `historico-local`, que não deve ser enviado.
- `bin/conferir-repo.sh` confere também o histórico, por último. Na pasta de trabalho ele termina em `REPROVADO` de propósito, por causa do `historico-local`; num clone do GitHub, que não traz esse ramo, essa parte passa.

### Como foi conferido

`bash bin/conferir-repo.sh`. Página aberta em Chrome sem janela em 375, 768 e 1440 px, sem rolagem horizontal nem requisição externa. Não testados: CI e Pages no GitHub, Safari, Firefox, leitor de tela, vistoria pela rede local, PHP-FPM e proxy HTTPS.

## T9

### Roteiro E2E

- Dois arquivos: `roteiro.spec.js` grava a história (prints e vídeo) e `regras.spec.js` confere o que não precisa aparecer no vídeo (recusas, acesso, teclado, temas, LGPD). Cada um sobe o próprio servidor com banco novo.
- Hora extra depende de um dia inteiro de uso, e a tela não aceita reserva com início antes de hoje. `tests/e2e/preparar.php` retira um carro com o relógio 2 dias e 2 h 30 atrás, pelos mesmos serviços, como o `ClosedRentalsSeeder` faz. Só roda com `APP_ENV=e2e`.
- O `php -S` não preenche `$_ENV`, então `LARAVEL_STORAGE_PATH` era ignorado pelo servidor e as fotos caíam no `storage` do projeto. O roteiro junta um `ini` temporário com `variables_order=EGPCS` por `PHP_INI_SCAN_DIR`.
- Navegador: canal `chromium` sem janela com `--lang=pt-BR`; o headless-shell mostrava as datas no formato americano. Nele a janela não fica abaixo de 500 px, então o vídeo do celular é gravado largo e recortado em 375 px.
- Fotos geradas no próprio navegador, sem dependência nova. A primeira leva a marca EXIF de rotação, para provar que o arquivo guardado fica em pé e sem EXIF.
- O `log-viewer` entra na conferência de requisição externa, mas não no axe: é tela de pacote e não faz parte do roteiro.

## Nome novo: fleetdue

Pedido do dono em 23/12/2026: trocar o nome no código, no desenho e no repositório. O nome é sempre em minúsculas.

### O que mudou de nome

- Comandos: `fleetdue:servir`, `fleetdue:criar-gerente` e `fleetdue:anonimizar-inativos`. Configuração em `config/fleetdue.php`, variáveis `FLEETDUE_*` e `APP_NAME="fleetdue"`. Não há apelido para os nomes antigos: quem já instalou troca o prefixo no `.env`. Como o nome do app entra no cookie de sessão, a pessoa entra de novo.
- Banco, rotas, papéis e regras não mudaram.
- "Locadora" continua onde é a palavra do domínio, ou seja, a empresa que usa o sistema: cláusulas e rubricas do contrato, "Acesso da equipe da locadora", a empresa de exemplo ("Locadora Exemplo", `FLEETDUE_NAME`), os textos que explicam para quem é o projeto e os testes do contrato.
- Portas dos testes e da conferência: 4580 no E2E, 4583 em `bin/conferir-repo.sh` e 4582 a 4589 em `ServeLimitsTest`. As portas 42xx citadas acima são das conferências antigas.

### Desenho

- Símbolo novo: um F feito da linha do tempo. A haste amarela é a hora de agora; as barras são locações. Saiu a placa com duas barras.
- Assinatura: placa de estrada, "fleet" em azul e "due" em amarelo. No sistema, o símbolo acompanha o nome escrito, porque `APP_NAME` pode ser trocado por quem instala.
- A linha de "agora" ficou amarela com fio escuro, no sistema e na página. É o uso previsto do amarelo.
- Primeira dobra: a frota inteira em 14 dias, com uma régua que muda a hora. Reserva vira "na rua", "encerrada" ou "atrasada", e o carro atrasado ocupa a agenda até voltar, como no sistema. O tempo anda sozinho uma vez, até a hora do exemplo, e no botão de tocar. Com movimento reduzido só a régua move a hora; sem JavaScript o quadro fica parado e completo.
- `site/frota.js` repete em poucas linhas a escolha do estado que o sistema faz em PHP. É demonstração, com dados fixos na própria página.
- O pedido recusado, que era a primeira dobra, virou a segunda seção.
- Archivo e IBM Plex Mono continuam; o título ficou maior.

### Evidências

Os prints das tarefas T2 a T8 mostravam a marca anterior e saíram. Os novos estão em `docs/evidencias/design/`, com o nome da tela, a largura e o tema. Os prints de `site/midia` saem em 2x, para o texto continuar nítido.

### E2E no Node 24

O `fetch` do Node 24 lança `setTypeOfService EINVAL` fora do `catch` quando o servidor cai no meio da conexão, e isso reprovava um teste às vezes, ao derrubar o servidor. A espera pela porta livre agora abre só um socket.

## Telas em três motores

Pedido do dono em 23/12/2026: todo projeto web responsivo e testado no Playwright, inclusive a página do GitHub.

- `tests/e2e/telas.spec.js` abre cada tela e estado em Chromium, Firefox e WebKit. Uma abertura vale para três larguras (com toque: 320, 375 e 768 px; com mouse: 1024, 1440 e 1920 px), e cada largura é medida nos dois temas, com e sem `prefers-reduced-motion`. O axe roda em 375 e 1440 px.
- A conferência antiga de axe e 375 px em `regras.spec.js` saiu: a nova cobre as mesmas telas. O visualizador de logs ficou lá, porque é tela de pacote.
- `preparar.php telas` completa o banco com frota cheia, nome longo, valor de sete dígitos, reservas de uma hora e contas em cada estado. O roteiro gravado continua com os dados curtos.
- `npm run e2e` roda tudo. O CI roda só `telas`, em um job para os três motores, porque preparar o projeto custa mais do que trocar de navegador. O roteiro grava vídeo e fica fora do CI.
- Navegadores no cache padrão do Playwright, não mais em `node_modules`. `E2E_PORTA` muda a porta (padrão 4580); com dois processos são usadas também a seguinte e as duas a partir de +4.
- No macOS o Firefox não abre se não puder criar pastas em `~/Library`. O teste dá a ele uma casa em `test-results/firefox`.
- `E2E_PUBLICADA=1` troca os arquivos de `site/` pela página que está no ar.

### Exceções da medida

- Nome do cliente ou serviço cortado dentro da barra da linha do tempo: o texto inteiro está no rótulo da barra e em "Ver em tabela".
- Barra de poucas horas com menos de 24 px: a mesma ação está em "Ver em tabela". Alargar a barra mostraria um período errado.
- Botão de ver a senha dentro do campo e link no meio de frase: ficam fora da regra de sobreposição e de alvo.
- Palavra com mais de 20 letras, e-mail e endereço podem quebrar no meio, e palavra comum pode quebrar no hífen. Marca e modelo de carro, não.
- Com diálogo, menu ou aviso aberto, só ele é cobrado; o que está atrás não recebe toque.

### O que mudou no desenho

- `select` com seta própria: com a aparência nativa o WebKit ignora a altura e a lista ficava com 22 px.
- Placa e nome do carro em duas colunas (`.vehicle`): o nome comprido quebra na coluna dele, não embaixo da placa.
- Na página, só a barra do carro estica, uma vez, quando a hora passa do combinado. Isso acontece também na abertura, porque o tempo anda sozinho de segunda até quarta às 10:00. A etiqueta "Atrasada" da legenda não se mexe. Antes a regra pegava as duas, e o corte sumia de uma vez em vez de abrir aos poucos.
- Marca e modelo com hífen não quebram no meio ("T-Cross", "Mercedes-Benz"). O componente `x-vehicle-name` prende a palavra de até 13 letras. O hífen continua o comum, e não o caractere que não quebra: assim a busca do navegador e o texto copiado seguem funcionando.
- Link com área de toque maior, sem mudar o texto. Recibo desce o valor quando ele não cabe ao lado. Contagens de "Hoje" em quatro colunas no tablet.

## Painel novo

Pedido do dono em 24/12/2026: cada projeto com desenho próprio. O plano está em `docs/plano.md`.

### Plano

- O plano do produto, já cumprido, passou a se chamar `docs/plano-produto.md`. `docs/plano.md` é o do painel novo.
- Ficam os sete contadores que já existem, e não os cinco da ficha: cada um é um número com teste.
- A conta da pessoa (configurações e sair) entra no menu de cadastros: sem barra lateral não há outro lugar.
- A locação tocada abre na rota dela, com a faixa do carro em cima, em vez de virar estado do painel.
- No painel, a régua da hora só marca o que vence até a hora escolhida. O estado gravado e os contadores não mudam.
- Nenhuma migration, tabela ou regra de negócio muda.

### Para onde foi cada item do menu

| Item da barra lateral | Lugar novo |
|---|---|
| Hoje | A marca, no começo da faixa. No celular, nas telas de dentro, também o link "Balcão" |
| Disponibilidade | Link "Buscar carro livre", no alto do painel. A rota `/disponibilidade` continua |
| Nova reserva | Botão na faixa |
| Locações | Link "Todas as locações", no pé do painel |
| Frota | Link "Frota" no cabeçalho da coluna de placas e no pé do painel |
| Manutenções | Contadores "Oficina" e "Revisões"; a tela completa, em "Todas as manutenções", no pé do painel |
| Multas | Contador "Multas"; a tela completa, em "Todas as multas", no pé do painel |
| Clientes, Tarifas, Usuários | Menu "Cadastros". Tarifas e Usuários só para quem tem a permissão |
| Configurações, Sair | No mesmo menu, com o nome da pessoa |

### Etapa 1: esqueleto e prova

- A linha do tempo presa sobe junto com a página quando é alta demais, até sobrarem 14rem para o detalhe. A altura dela é medida na tela e vira também a folga do foco do teclado (`scroll-padding-top`). Só com `position: sticky`, uma frota com várias faixas por carro esconderia as últimas linhas.
- O WebKit ignora `scroll-padding-top` ao focar e deixava a linha focada embaixo da parte presa. O painel confere o item focado pelo teclado e o traz para a parte visível. A linha do tempo continua presa nos três motores.
- Carro escolhido vence contador escolhido. Endereço com lista ou carro desconhecido mostra o painel comum.
- As ocupações do carro, embaixo, saem do mesmo componente da linha do tempo (`table="only"`), para não repetir a regra de estado das barras.
- `VehicleSchedule::fleet()` passou a agrupar os três "ou" da consulta. O resultado é o mesmo; sem o grupo, o filtro de carros valeria só para o último deles e a lista "Atrasadas" traria a frota ativa inteira.
- A faixa lê as listas inteiras em toda tela só para contar, e em `/hoje` elas são lidas duas vezes. São sete consultas num SQLite local; se pesar, vira `count()`.
- A faixa é desenhada na abertura da página. Uma ação que não muda de tela só atualiza os contadores na navegação seguinte.
- No celular o nome do carro fica numa linha própria, parada, acima da placa presa e dos dias. A coluna de 96 px não comporta nome comprido, e esconder o nome deixaria só a placa.
- "Todas as locações", "Todas as manutenções", "Todas as multas" e "Frota" ficam no pé da metade de baixo, sempre, em vez de um link no fim de cada lista.
- Alvo de 44 px em toque e também em janela menor que 1024 px, pelo token `--control-height`: Firefox e WebKit de teste não informam `pointer: coarse`. As nove opções de combustível quebram em duas fileiras no celular por isso.
- O job `telas` continua um só para os três motores e passou a rodar também `regras`, porque a navegação mudou. As fotos ficam 14 dias no artefato `telas`. Para repetir só uma parte: `gh workflow run ci.yml --ref <branch> -f testes="telas -g painel"`.

### Etapa 2: design system

- Conferido dentro dos pacotes `@fontsource/overpass@6.0.0` e `@fontsource/overpass-mono@6.0.0`: licença OFL 1.1 nos dois; "ã, õ, ç, é, à, ü" e as outras vogais acentuadas, maiúsculas e minúsculas, presentes em todos os pesos usados.
- Algarismo tabular: a Overpass sai de fábrica com algarismo de largura variável (o 1 é mais estreito), mas tem o recurso `tnum`, com os dez algarismos na mesma largura nos pesos 400, 700 e 800. Tabela, contador e quadro ligam `tabular-nums`. Placa, hora e dinheiro ficam na Overpass Mono.
- A Overpass Mono tem o peso 500. Ficam 400 e 500, como planejado.
- A Overpass não entra com peso 500: o que era 500 virou 700 (botão, rótulo de campo, erro) ou 400 (contador, nome do carro, aviso).
- A maiúscula da Overpass fica um décimo de letra acima do meio da linha. `ascent-override` e `descent-override` no `@font-face` corrigem isso. Navegador que não os conhece mostra o texto cerca de 1,5 px mais alto, sem perder nada.
- Os tokens `late` e `late-bg` saíram: atrasada usa `signal` e `on-signal`. O fundo do aviso de erro virou `danger-bg`, para o vermelho ter um nome só. Entrou `--stroke`, a borda de 1,5 px.
- "Horário já passou", nas listas do painel, também virou selo amarelo: é hora vencida, não erro.
- Os estados dos controles saem de uma regra só: cada peça declara a cor da face em `--face`, e o mouse e o clique puxam essa cor para a do texto. Desligado é cinza com borda tracejada. Link desligado é link sem `href`.
- O escolhido no menu de cadastros, nas abas e no tema é azul cheio. A borda grossa de um lado só, nas abas e nos avisos, saiu.
- "BRASIL" na placa subiu de 9 para 14 px, o menor tamanho permitido. A placa continua cabendo na linha de 40 px.
- A partir de 768 px o contador põe o número em cima do nome, para os sete caberem numa linha com texto de 16 px.
- A tabela vira blocos abaixo de 69rem de largura útil, e não 52rem: a letra maior precisa de mais espaço.
- Em `design-system.html` os estados "sob o mouse", "foco" e "pressionado" são cópias das próprias regras de `components.css`, feitas por script. O axe mede o contraste deles junto com o resto.
- A Overpass Mono junta "fl" e "ff" numa letra só e desalinha a coluna. As ligaduras ficam desligadas em placa, código, dinheiro e hexadecimal.
- A legenda da linha do tempo passou de "R · Reservada" para "R: Reservada": na Overpass o ponto do meio cola na palavra seguinte.

### Etapa 3: as outras telas e a régua da hora

- A faixa do carro recebe o número da locação, e não o do carro (`:rental-id`): o próprio componente lê o carro a cada desenho. Assim, trocar o carro ou o período na ficha atualiza a faixa, pelo evento `rental-changed`, e a Blade não consulta o banco.
- A janela da faixa começa hoje. Quando a locação já acabou ou começa depois dos 14 dias, começa no dia dela: sem isso a ficha encerrada mostraria um carro "livre" e nenhuma barra marcada. A coluna da esquerda diz as datas, e a linha "agora" só aparece se hoje estiver na janela.
- A barra da locação aberta leva `aria-current` e borda de 3 px na cor do texto. No celular a faixa já abre rolada até ela.
- Cada barra leva `data-due` e `data-state`, e não `data-from` e `data-to`: as posições são arredondadas para baixo e cortadas na janela, e um carro que volta às 10:45 ficaria amarelo às 10:00. `data-due` é a hora cheia em que o balcão tem de agir (volta de quem está na rua, saída de quem está reservado), arredondada para cima. O que já venceu não tem hora.
- A régua marca o que vence depois de agora e até a hora escolhida. Reserva que já passou da saída não é marcada: ela tem contador e lista próprios ("Não retiradas").
- O texto da régua conta os carros da página à vista e diz isso quando há mais de uma página.
- A régua fica fora da área que rola de lado, com as mesmas colunas dela. No celular prende no alto enquanto os carros passam, e os dias rolam sozinhos para a linha não sair da vista. Também aparece em Disponibilidade, que usa a mesma linha do tempo.
- "Assentar" é a linha voltar à espessura normal em 120 ms quando a régua é solta. A posição não desliza: são horas cheias.
- Título e ações ficam juntos, à esquerda, com a explicação na mesma linha. A tabela da tela encosta nas bordas da janela, como a linha do tempo.
- Ficha, retirada, devolução, cliente, reserva e configurações usam `.sheet`: duas metades da largura da janela a partir de 1024 px, uma coluna abaixo disso.
- As fotos da vistoria saíram para `livewire/inspections/photos`, para ficarem na segunda coluna. Na devolução a ordem passou a ser vistoria, avarias, fotos e fechamento.
- Em tela larga, entrada e erro viram uma placa deitada: a faixa azul com o fio amarelo de um lado, os campos do outro.

### Etapa 4: a página do projeto

- A linha do tempo organiza a página inteira. Cada seção abre com o mesmo cabeçalho de dias, de borda a borda, com o dia dela em azul: retirada na quarta 06, devolução na sexta 08, fecho no domingo 17, a última coluna. Texto fica na coluna dos carros e foto na coluna dos dias.
- Os dias e os carros dessas faixas saem do exemplo que já existia: o T-Cross sai em 06/01 às 14:00 e o Compass ainda está atrasado em 08/01. Os números do recibo e dos pedidos não mudaram.
- "Dois clientes, um carro" fica na primeira seção, com uma linha só dela embaixo do exemplo, e não por cima das barras dele: a resposta sobre o Compass só vale enquanto ele está atrasado, e a régua do exemplo muda isso.
- No celular só o exemplo rola de lado. As outras linhas mostram os 14 dias na largura da tela: sem JavaScript, o pedido escolhido aparece sem rolar.
- Da galeria ficaram o vídeo (com a tela Hoje na capa), a vistoria, o contrato e a devolução. Disponibilidade, reserva, multas e clientes viraram texto no passo deles. As imagens continuam em `site/midia`, porque o roteiro as grava.
- Os contadores têm 20 px e ficam embaixo da linha em qualquer largura. "Próxima devolução" é uma hora, não uma contagem: no celular fica em cima das duas fileiras de dois.
- Tocar nos dias também para a cena de abertura, e a linha "agora" volta à vista quando a régua anda.

### Etapa 5: fecho

- A revisão achou quatro defeitos de composição, corrigidos onde a peça foi desenhada: a lista de um contador com um item só ficava numa coluna de 370 px numa tela de 1920, e passou a usar a largura da lista; o botão "Buscar" descia quando um campo ao lado mostrava erro; título colado na linha do tempo e na tabela de carros livres; "A partir de" e "Diária (R$)" se liam como uma frase só no cadastro de tarifa em 375 px.
- `docs/evidencias/design/` guarda as mesmas telas de antes, mais as novas do painel, e não as 75 que o teste fotografa: tudo daria mais de 140 MB num repositório público. As outras saem do artefato `telas`, que o CI refaz a cada envio. As fotos foram recomprimidas em JPEG, sem mudar de tamanho.
- As duas fotos da primeira dobra ficam em cinza ao lado das coloridas (`hoje-dobra-*-cinza.jpg`), que é a prova pedida: sem a cor, o desenho ainda tem de ser deste projeto.
- `bin/conferir-repo.sh` lê o histórico de todos os ramos da pasta, e a pasta de trabalho guarda, só no computador, o histórico antigo que não vai ao ar (D2 em `docs/validacao.md`). A conferência roda num clone com o ramo enviado, que é o que o público recebe. O script não mudou.
