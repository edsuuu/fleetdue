# locadora: plano de implementação

> Para quem executa: use `superpowers:subagent-driven-development` ou `superpowers:executing-plans`, tarefa por tarefa, com teste primeiro. Leia antes `docs/objetivo.md` e `docs/arquitetura.md`: este plano parte deles e não repete o que está lá.

**Objetivo:** a locadora controla da reserva à devolução, com a garantia de que um veículo nunca tem duas ocupações no mesmo período.

**Arquitetura:** domínio puro (`app/Domain`) cercado por serviços com transação (`app/Services`) e telas Livewire finas. A regra central mora em gatilhos do SQLite; `VehicleSchedule::write` é a única porta de escrita na agenda e também recusa veículo com ocupação vencida (carro que não voltou).

**Stack:** PHP 8.4, Laravel 13.49.0, Livewire 4.4.13, Fortify 1.45.0, spatie/laravel-permission 8.6.5, owen-it/laravel-auditing 14.0.8, Tailwind 4.3.5, Vite 8.4.5, SQLite 3.54. Teste: Pest 4.7.8, Larastan 3.16.0, Pint 1.33.0, Rector 2.9.4. E2E: `@playwright/test` 1.66.1 e `@axe-core/playwright` 4.14.1.

**Skills:** `ponytail`, `clean-code`, `clean-architecture`, `system-design`, `style-edsu`, `laravel-best-practices`. Nas telas e na página, `front-end-design-system`.

## Regras globais

- Comando pesado (`composer install`, `composer check`, `npm ci`, `npm run build`, E2E) roda como `python3 ../programa/bin/vez pesado 3 <comando>`. Servidor não usa `vez`.
- Portas só de 4200 a 4209 em `127.0.0.1`: `php artisan locadora:servir --host=127.0.0.1 --port=4200` (nunca `php artisan serve` puro, que sobe sem os limites de envio); Vite em desenvolvimento com `--port 4201 --strictPort`. As provas usam `npm run build`, não o servidor do Vite. Encerre só o que você iniciou.
- Temporários só em `mktemp -d /private/tmp/locadora-XXXXXX`. PHPStan usa `storage/phpstan`, não `/tmp`.
- Nenhuma dependência além da stack. `composer.json` sem `*`; `composer.lock` e `package-lock.json` versionados.
- Dinheiro é `int` em centavos. Data de período passa por `Period`. Toda escrita em `rentals` e `maintenances` passa por `VehicleSchedule::write`.
- Escrita em modelo auditado é sempre pelo Eloquent, inclusive mudança de estado: `UPDATE` pelo query builder não gera auditoria. `DB::table` só em teste.
- Teste que confere a tabela `audits` liga `config(['audit.console' => true])` e confere que existe ao menos uma linha do registro testado. O padrão do pacote em console é não auditar, e o teste passaria sem provar nada.
- Teste que depende de "agora" usa `travelTo`.
- Tabela ou coluna nova só as listadas em `docs/arquitetura.md`. Fora disso, registre em `docs/decisoes.md` antes.
- Estilo `style-edsu`: `declare(strict_types=1)`, classes `final`, retorno cedo, sem abreviação, `Log::channel(...)`, rota de tela com `Route::view()`, `mount()` primeiro e `render()` por último, sem `@php` na Blade, classe condicional com `@class`.
- Texto de tela nova direto em português na Blade. Não edite `lang/`.
- Testes rodam com `.env.testing`. Dado pessoal de teste é sempre gerado.
- Cada tarefa registra o que decidiu em `docs/decisoes.md`, numa seção `## T<n>` acrescentada ao final.
- Commits locais, pequenos, uma linha (`feat: ...`, `fix: ...`), sem coautoria de IA, sem push.
- Simplificação consciente leva comentário `ponytail:` com o teto e a saída.
- O que não foi executado é escrito como não testado.
- Em tarefa paralela (T3 e T4), falha de estilo ou análise em arquivo da outra tarefa não é sua: confira com `git status` e rode a prova de novo no fim.

## Fluxo

T1 fio completo → T2 identidade → (T3 frota, tarifas, manutenção, multas ∥ T4 clientes, LGPD, usuários) → T5 painel, disponibilidade, reserva → T6 retirada, vistoria, contrato → T7 devolução e fechamento → T8 repositório e página → T9 QA.

Resultado esperado no fim: os 28 critérios de `docs/objetivo.md` com comando e saída em `docs/validacao.md`, e `site/` com prints e vídeo do produto.

## Cenários que o pedido não cita e o plano cobre

| Cenário | Onde |
|---|---|
| Dois atendentes reservam o mesmo carro no mesmo segundo | T1, gatilho e teste com 8 processos |
| Caminho esquecido grava direto no banco | T1, gatilho vale para qualquer `INSERT` ou `UPDATE` |
| Data em formato diferente fura a comparação de texto | T1, `CHECK` de formato canônico |
| Transação que lê e depois escreve falha com "database is locked" | T1, `transaction_mode` IMMEDIATE |
| Clique duplo em "confirmar" | T1, transição com `WHERE status = ?` |
| Manutenção marcada em cima de reserva | T1 e T3 |
| Tarifa muda depois da reserva | T3, cópia na locação |
| Senha fixa do seed do template | T1, sai; entra `locadora:criar-gerente` |
| CPF em log, auditoria ou URL | T4 |
| Troca de `APP_KEY` quebra a busca por CPF | T4, documentado como limite |
| Cliente pede para apagar os dados com contrato em aberto | T4, recusa com motivo |
| Carro reservado ainda não voltou | T6, troca de veículo na retirada |
| Foto com GPS no EXIF, deitada, gigante ou falsa | T6 |
| Banco falha depois de gravar as fotos | T6, arquivos apagados |
| Devolução atrasada em cima da reserva ou da manutenção seguinte | T7, resolver cada ocupação atingida antes de fechar |
| Carro atrasado na rua aparece como livre e é prometido a outro cliente | T1 (serviço) e T5 (busca), ocupação vencida |
| Manutenção que passou do fim sem ser concluída | T1 e T3, mesma regra |
| Multa de infração ocorrida durante o atraso, com a locação ainda aberta | T3 |
| Período combinado some quando a devolução muda `ends_at` | T1 (coluna `contracted_ends_at`), T6 e T7 |
| Dado pessoal antigo sobrevive à anonimização dentro de `audits` | T1 (`$auditExclude`) e T4 (teste com auditoria ligada) |
| Cliente com multa pendente pede exclusão | T4, recusa na tela e no comando |
| PHP padrão recusa foto acima de 2 MB e POST acima de 8 MB | T1 (`locadora:servir`), T6 (uma foto por requisição, aviso) e T9 (fotos em tamanho real) |
| Tratamento de foto dentro da transação trava os outros atendentes | T6, GD antes da transação |
| Reserva retirada depois do fim, devolução no mesmo minuto, manutenção concluída antes do início | T6, T7 e T3, recusa com mensagem em vez de erro do `CHECK` |
| Atendente tenta abrir a vistoria no celular e não conecta | T8, seção do README |
| Devolução antes do previsto | T7, cobra o tempo usado e libera o carro |
| Multa chega de data sem locação | T3 |
| Reserva nunca retirada | T5, lista "não retiradas" |
| Página pedindo fonte a terceiro | T2 e T9 |

## Foco de revisão

1. Sobreposição por qualquer caminho: `tests/Feature/Scheduling` (T1).
2. Centavo perdido em hora extra ou faixa: tabela de `RentalPricingTest` (T1).
3. Dado pessoal vazando: `tests/Feature/Privacy` (T4).
4. Foto pública ou com EXIF: `tests/Feature/Inspections` (T6).
5. Ação restrita chamada direto por atendente: `tests/Feature/Rates/AccessTest.php` (T3) e `tests/Feature/Users/AccessTest.php` (T4).
6. Carro que não voltou sendo oferecido: `tests/Feature/Scheduling/OverdueTest.php` (T1).
7. Foto de celular de verdade passando pelo servidor do README: `tests/Feature/Setup/ServeLimitsTest.php` (T1) e roteiro E2E (T9).

---

## T1. Fio de ponta a ponta

**Papel:** dev-back · **Modelo:** opus · **Effort:** high · **Depende:** nada

**Arquivos:**
- Base: copie o template com `rsync -a --exclude .git --exclude .idea --exclude .env --exclude .DS_Store --exclude composer.lock --exclude pnpm-lock.yaml --exclude create-project.sh --exclude README.md --exclude database/database.sqlite ../template-laravel/ ../locadora/`. O template é somente leitura.
- Ajustar: `composer.json` (versões da stack, sem `*`, `check` = `phpstan` + `lint:check` + `test`), `package.json` (`npm`, sem `packageManager`), `.env.example` (SQLite, `APP_TIMEZONE`, `APP_DEBUG=false`, `DEBUGBAR_ENABLED=false`, sem `SESSION_SECURE_COOKIE`), `.env.testing`, `.gitignore`, `phpstan.neon` (`tmpDir: storage/phpstan`, 2 processos), `config/app.php`, `config/database.php`, `config/fortify.php` (sem cadastro e sem verificação de e-mail), `config/logging.php` (canais `operacao` e `lgpd`), `app/Providers/AppServiceProvider.php` (gates), `bootstrap/app.php` (`trustProxies` lendo `TRUSTED_PROXIES`), `app/Models/User.php`, `tests/Pest.php`, `tests/TestCase.php` (`withoutVite`), testes do template que dependiam de cadastro. Migration de permissões republicada da versão instalada.
- Criar: `config/locadora.php`; migrations de `categories`, `rate_tiers`, `vehicles`, `customers`, `rentals` (com `contracted_ends_at`), `maintenances` e `fines`, com gatilhos, índice parcial e `CHECK`; `app/Domain/{Money,Period,Cpf,Plate,RateSnapshot,RentalPricing}.php`; `app/Models/{Category,RateTier,Vehicle,Customer,Rental,Maintenance,Fine}.php` e factories; `app/Services/{VehicleSchedule,RentalService}.php`; `app/Exceptions/{VehicleUnavailableException,OperationRefusedException}.php`; `app/Console/Commands/{CreateManager,Serve}.php`; `database/seeders/{RolesSeeder,DemoSeeder}.php` (o `DemoSeeder` também chama as classes de `database/seeders/Demo/`); `routes/web.php` (carrega `routes/areas/*.php`), `routes/areas/rentals.php`; `app/Livewire/Rentals/{Index,Create}.php` com as Blades; `README.md` mínimo.
- Testes: `tests/Unit/Domain/{Money,Period,Cpf,Plate,RentalPricing}Test.php`, `tests/Unit/ArchTest.php`, `tests/Feature/Scheduling/{NoOverlapTest,ConcurrencyTest,RentalServiceTest,OverdueTest}.php`, `tests/Support/reserve-worker.php`, `tests/Feature/Rentals/ReserveTest.php`, `tests/Feature/Setup/ServeLimitsTest.php`.
- Crie o repositório Git e inclua `docs/` do planejamento no primeiro commit.

**Resultado:** clone → `composer setup` → `php artisan db:seed --class=DemoSeeder` → `php artisan locadora:servir` → login → "Nova reserva" (cliente, veículo, início, fim) → a reserva aparece em "Locações" com valor estimado. Segunda reserva no mesmo veículo e período é recusada com a mensagem do conflito. `RentalService` já tem `reserve`, `reschedule`, `swapVehicle` e `cancel`. `Customer` já cifra CPF e CNH, mantém `cpf_hash` e deixa todo campo pessoal fora da auditoria. `VehicleSchedule::conflicts` já trata ocupação vencida. `RentalPricing` passa na tabela inteira da arquitetura.

**Pontos que não podem faltar:**
- `ConcurrencyTest`: banco em arquivo novo dentro de `storage/framework/testing/`, migrado por `php artisan migrate` em processo filho; 8 processos `tests/Support/reserve-worker.php` pelo `Process::pool`; exatamente 1 termina com sucesso, 7 com `VehicleUnavailableException`, 1 linha no banco, 0 erro de outro tipo.
- `NoOverlapTest`: `INSERT` e `UPDATE` direto pelo `DB::table`, manutenção × locação, reativar cancelada, período encostado (aceito), data fora do formato (recusada), carga aleatória com semente fixa terminando com 0 sobreposição.
- `ArchTest`: `App\Domain` não usa `Illuminate` nem `Carbon`; nenhum `float` em `app/Domain`.
- `Money`: recusa negativo, vazio e mais de duas casas; não usa `float` nem para formatar.
- `OverdueTest`, com `travelTo`: locação `open` com fim vencido faz `conflicts` acusar o veículo para qualquer período, inclusive daqui a um mês; `reserve`, `reschedule` e `swapVehicle` para esse veículo são recusados com "carro ainda não voltou"; o mesmo com manutenção vencida sem `completed_at`; depois de fechar a locação ou gravar `completed_at` na manutenção (direto no modelo, pois `close` é de T7 e `complete` de T3), o veículo volta. A conferência roda dentro da transação `IMMEDIATE`.
- Transição de estado: `cancel` duas vezes na mesma reserva faz uma só e a segunda recebe `OperationRefusedException`; com `audit.console` ligado, `audits` tem a linha com `status` de antes e de depois.
- `Serve` (`locadora:servir`) estende `Illuminate\Foundation\Console\ServeCommand` e só acrescenta `-d upload_max_filesize`, `-d post_max_size` e `-d memory_limit` em `serverCommand()`. `ServeLimitsTest` confere os três `-d` no comando montado e, com o servidor de pé numa porta livre de 4202 a 4209, que `/up` responde e que um POST multipart de 9 MB em `/login` não volta 413. O teste encerra o processo que abriu.
- `README.md` mínimo já manda usar `php artisan locadora:servir`.

**Prova:** `python3 ../programa/bin/vez pesado 3 composer check && php artisan test tests/Feature/Scheduling tests/Feature/Setup`

## T2. Identidade, design system e navegação

**Papel:** dev-front · **Modelo:** sonnet · **Effort:** high · **Depende:** T1

**Arquivos:** `docs/referencias.md`, `site/tokens.css`, `site/design-system.html`, `resources/css/app.css`, `vite.config.js`, `resources/views/layouts/app.blade.php`, `resources/views/components/**` (os do template e os novos `plate`, `status`, `money`, `fuel`, `page-header`, `table`, `empty`, `sidebar`), marca e favicon próprios, Blades de `auth`, `settings` e de T1, `tests/Unit/DesignTokensTest.php`, `tests/Feature/LayoutTest.php`.

**Resultado:** o app com a direção "Balcão e pátio" e os tokens de `docs/arquitetura.md`, em claro e escuro. `site/design-system.html` mostra tokens e componentes funcionando, sem build. Menu lateral com todas as áreas da tabela de rotas, cada item atrás de `Route::has()`. Link "pular para o conteúdo", foco visível, `prefers-reduced-motion`. Fontes servidas pelo próprio app.

**Pontos que não podem faltar:**
- `DesignTokensTest` lê `site/tokens.css` e confere cada par da arquitetura: 4,5:1 para texto, 3:1 para borda de campo e foco, nos dois temas.
- O mesmo teste falha se alguma Blade usar cor literal (`#abc`) ou classe de paleta do Tailwind (`zinc`, `red`, ...) em vez de token.
- `LayoutTest`: página autenticada tem `lang="pt-BR"`, um `main`, link de pular e nenhum endereço externo no HTML.

**Prova:** `python3 ../programa/bin/vez pesado 3 composer check && python3 ../programa/bin/vez pesado 3 npm run build && php artisan test tests/Unit/DesignTokensTest.php`

## T3. Frota, tarifas, manutenção e multas

**Papel:** dev-back · **Modelo:** sonnet · **Effort:** high · **Depende:** T2

**Arquivos:** `routes/areas/{fleet,rates,maintenances,fines}.php`; `app/Livewire/{Fleet,Rates,Maintenances,Fines}/**` e Blades correspondentes; `app/Services/{MaintenanceService,FineService}.php`; ajustes em `app/Models/{Vehicle,Category,RateTier,Maintenance,Fine}.php` (a tabela `fines` já vem de T1); `database/seeders/Demo/FleetExtrasSeeder.php`; `tests/Feature/{Fleet,Rates,Maintenance,Fines}/**`. Não toque em `Customer` nem nos arquivos de T4.

**Resultado:** gerente cadastra categorias com faixas de tarifa, franquia de km e preço do oitavo de combustível; cadastra, edita e desativa veículos (placa antiga e Mercosul). Manutenção agendada, remarcada, concluída e cancelada pela agenda, com alerta de revisão por quilometragem. Multa lançada por placa e data acha a locação e o cliente, inclusive durante atraso; estados pendente, repassada e quitada; taxa administrativa. Critérios 4, 11, 18, 19 e a parte de tarifas do 24.

**Pontos que não podem faltar:**
- Tarifas só para gerente, na tela e na ação. `tests/Feature/Rates/AccessTest.php` chama cada ação de tarifas como atendente, pelo `Livewire::test`, e espera 403.
- Categoria sempre com faixa de 1 dia. Valor em reais digitado vira centavos por `Money`.
- `RateSnapshotTest`: mudar a faixa depois da reserva não muda `estimated_total_cents`.
- Multa com data na fronteira do período (`starts_at` entra, `ends_at` não, em locação `closed`) e multa sem locação.
- Multa com infração depois do fim previsto e locação ainda `open` liga à locação e ao cliente. Infração no futuro é recusada.
- `MaintenanceService::complete`: antes do início é recusado com "a manutenção ainda não começou: cancele ou remarque"; durante, encurta `ends_at`; depois do fim previsto, mantém `ends_at` e grava `completed_at`. Um teste para cada.
- Manutenção vencida sem conclusão mantém o veículo ocupado (regra de T1); concluir ou cancelar libera. Agendar ou remarcar manutenção em veículo com ocupação vencida é recusado.

**Prova:** `python3 ../programa/bin/vez pesado 3 composer check && php artisan test tests/Feature/Fines tests/Feature/Maintenance tests/Feature/Rates`

## T4. Clientes, LGPD e usuários

**Papel:** dev-back · **Modelo:** sonnet · **Effort:** high · **Depende:** T2

**Arquivos:** `routes/areas/{customers,users}.php`; `app/Livewire/{Customers,Users}/**` e Blades; `app/Services/CustomerPrivacy.php`; `app/Console/Commands/AnonymizeInactiveCustomers.php`; ajustes em `app/Models/Customer.php`; `tests/Feature/{Customers,Privacy,Users}/**`. Não toque nos arquivos de T3.

**Resultado:** cadastro e busca de clientes (nome ou CPF exato), com CPF mascarado na lista e dado completo só na ficha, com registro no canal `lgpd`. Exportação em JSON, anonimização e comando de retenção, os dois usando `CustomerPrivacy::blockers`. Gerente cria, desativa e redefine senha de usuários. Critérios 21 a 23 e o 24 menos tarifas.

**Pontos que não podem faltar:**
- `EncryptionTest` lê a coluna crua pelo `DB::table` e não acha os dígitos.
- `ExposureTest`, com `audit.console` ligado, cria, edita e abre um cliente e depois varre `storage/logs` e a tabela `audits` atrás do CPF e da CNH: zero ocorrência, e `audits` tem ao menos uma linha desse cliente.
- `DataSubjectTest`, com `audit.console` ligado: cria o cliente, muda o telefone, anonimiza e procura nome, CPF, CNH, nascimento, telefone (o antigo e o novo) e e-mail em todas as colunas de `customers` e de `audits`: zero ocorrência. O canal `lgpd` registra quem anonimizou qual id.
- `AccessTest` chama cada ação restrita de usuários, exportação, anonimização e visualizador de logs como atendente, pelo `Livewire::test`, e espera 403. Tarifas ficam no teste de T3.
- Anonimizar com reserva, com locação em aberto ou com multa `pending` ligada a locação do cliente é recusado com o motivo, na tela e no comando `locadora:anonimizar-inativos` (que pula o cliente e informa quantos pulou). O teste cria a multa pela factory de `Fine`, que vem de T1.

**Prova:** `python3 ../programa/bin/vez pesado 3 composer check && php artisan test tests/Feature/Privacy tests/Feature/Users`

## T5. Painel, disponibilidade e reserva

**Papel:** dev-front · **Modelo:** sonnet · **Effort:** high · **Depende:** T3, T4

**Arquivos:** `routes/areas/{today,availability}.php`, `routes/web.php` (entrada vai para `today`), `config/fortify.php` (destino do login); `app/Livewire/Today/Index.php`, `app/Livewire/Availability/{Search,Timeline}.php`, `app/Livewire/Rentals/{Index,Create,Show}.php` e Blades; `resources/views/components/timeline.blade.php`; consultas em `app/Services/VehicleSchedule.php`; `tests/Feature/{Today,Availability,Rentals}/**`.

**Resultado:** tela "Hoje" com as sete listas do critério 20. Busca de disponibilidade por período e categoria com valor estimado e botão de reservar. Linha do tempo de 14 dias por veículo, navegável por teclado, com equivalente em tabela para leitor de tela. Ficha da locação com alterar período, trocar veículo e cancelar. Critérios 6, 7, 8 e 20.

**Pontos que não podem faltar:**
- A linha do tempo é CSS grid renderizado no servidor, sem biblioteca de calendário.
- Trocar veículo só oferece veículos livres no período inteiro.
- Busca e troca usam `VehicleSchedule::conflicts`: veículo com locação em aberto vencida ou manutenção vencida não aparece, qualquer que seja o período. Teste com `travelTo` na busca e na troca. Na linha do tempo a ocupação vencida vai até o fim da janela, com o selo de atraso.
- Erro de conflito mostra qual ocupação conflita.

**Prova:** `python3 ../programa/bin/vez pesado 3 composer check && php artisan test tests/Feature/Availability`

## T6. Retirada, vistoria com foto e contrato

**Papel:** dev-back · **Modelo:** sonnet · **Effort:** high · **Depende:** T5

**Arquivos:** migrations e modelos de `inspections` e `inspection_photos`; `app/Services/InspectionService.php`; `RentalService::pickUp`; `app/Livewire/Pickup/Form.php` e Blade; `app/Http/Controllers/PhotoController.php`; `routes/areas/pickup.php`; `resources/views/rentals/{contract,contract-clauses}.blade.php`; `resources/css/print.css`; componente de grade de fotos; botão de retirada na ficha da locação; apagar fotos em `AnonymizeInactiveCustomers`; `tests/Feature/{Pickup,Inspections,Contract}/**`; `tests/Support/photo.php` (gera JPEG de teste com EXIF de orientação e GPS).

**Resultado:** retirada em 375 px: confere CNH, registra km, combustível, checklist e fotos pela câmera do celular (`capture="environment"`), uma foto por requisição, e abre o contrato. Contrato imprimível em A4, com o período de `starts_at` a `contracted_ends_at`. Critérios 5, 12, 13, 14 e a parte de fotos do 23.

**Pontos que não podem faltar:**
- Foto guardada não tem EXIF, está em pé e tem lado maior ≤ 1600 px. Arquivo com mais de 50 megapixels ou que não é imagem é recusado antes de decodificar.
- Visitante não abre `/fotos/{photo}`.
- Campo de arquivo simples, sem `multiple`: cada foto sobe sozinha e entra numa lista `#[Locked]`. Tipo, tamanho e megapixels são conferidos na chegada.
- Ordem ao concluir: GD regrava as fotos antes da transação; dentro de `VehicleSchedule::write` só entram a vistoria, as linhas de foto e o `pickUp`; se a transação falhar, os arquivos regravados são apagados. Teste força a falha e confere a pasta vazia.
- `InspectionService::serverLimitProblem()` compara `upload_max_filesize` e `post_max_size` com `max_photo_kb`. Com limite menor, a tela mostra o aviso com o comando `php artisan locadora:servir`; o evento `livewire-upload-error` mostra mensagem clara. Teste do aviso com o limite simulado.
- `pickUp` grava `contracted_ends_at`. Reserva com fim previsto já vencido: `pickUp` recusa, a tela pede o novo fim e conclui com ele; teste com `travelTo`.
- Retirar carro que ainda está na rua, ou em manutenção vencida, é recusado e a tela oferece troca.
- Abrir o contrato registra acesso no canal `lgpd`.

**Prova:** `python3 ../programa/bin/vez pesado 3 composer check && php artisan test tests/Feature/Inspections tests/Feature/Pickup tests/Feature/Contract`

## T7. Devolução e fechamento

**Papel:** dev-back · **Modelo:** opus · **Effort:** high · **Depende:** T6

**Arquivos:** migration e modelo de `rental_charges`; `RentalService::close`; `app/Livewire/Return/Form.php` e Blade; `routes/areas/return.php`; lançamentos e multas na ficha da locação; `database/seeders/Demo/ClosedRentalsSeeder.php` (locações fechadas e uma em aberto com fim previsto vencido, para o painel e para o roteiro de T9); `tests/Feature/Return/**`.

**Resultado:** devolução em 375 px com vistoria, avarias e fechamento calculado por `RentalPricing`. Período encerra na hora da devolução, veículo fica livre e com a quilometragem nova. Atraso que alcança reserva ou manutenção seguinte obriga resolver cada uma antes de fechar. O fim combinado continua no contrato. Critérios 15, 16 e 17.

**Pontos que não podem faltar:**
- Os valores do teste de fechamento são os da tabela da arquitetura, linha a linha.
- Fechar duas vezes a mesma locação não duplica lançamento.
- `LateReturnTest`: depois de qualquer caminho de atraso, a consulta de sobreposição do `NoOverlapTest` dá zero. Casos: atraso sobre reserva (trocar veículo, cancelar) e atraso sobre manutenção (adiar para a devolução, cancelar). A tela lista toda ocupação atingida, dos dois tipos, com a decisão de cada uma; `close` aplica as decisões e fecha na mesma transação, com um só "agora", ignorando na conferência de ocupação vencida a locação que está sendo fechada. Sem decisão para alguma, nada é gravado.
- Fechar com atraso e reabrir o contrato: o período mostrado é o mesmo de antes do fechamento (`starts_at` a `contracted_ends_at`); a ficha mostra o fim combinado e a devolução real. Com `audit.console` ligado, `audits` tem a transição `open` → `closed` com `ends_at` de antes e de depois.
- Devolução no mesmo minuto da retirada é recusada com mensagem, sem erro do `CHECK`.
- As fotos da devolução seguem a mesma ordem de T6: GD antes da transação.
- Devolução antecipada libera o carro para reserva a partir daquele minuto.

**Prova:** `python3 ../programa/bin/vez pesado 3 composer check && php artisan test tests/Feature/Return`

## T8. Repositório, CI e página

**Papel:** dev-front · **Modelo:** sonnet · **Effort:** medium · **Depende:** T7

**Arquivos:** `LICENSE` (MIT), `CONTRIBUTING.md`, `CODE_OF_CONDUCT.md`, `SECURITY.md`, `.github/ISSUE_TEMPLATE/{bug.yml,ideia.yml,config.yml}`, `.github/PULL_REQUEST_TEMPLATE.md`, `.github/workflows/{ci.yml,pages.yml}` (saem `lint.yml` e `tests.yml` do template), `README.md`, `README.en.md`, `docs/primeiras-tarefas.md`, `site/index.html`, `site/estilo.css`, `site/midia/.gitkeep`, `bin/conferir-repo.sh`.

**Resultado:** README em português que leva do clone ao uso com `php artisan locadora:servir`, com limites conhecidos, backup e aviso da `APP_KEY`; seção "Vistoria pelo celular" (`--host=0.0.0.0`, endereço na rede local, só em rede de confiança) e seção "Produção" (`APP_ENV=production`, `APP_DEBUG=false`, `DEBUGBAR_ENABLED=false`, HTTPS por proxy com `SESSION_SECURE_COOKIE=true` e `TRUSTED_PROXIES`, limites do PHP-FPM e do proxy: 10M, 12M, 512M e corpo de 12 MB); versão curta em inglês. CI em PHP 8.4 e 8.5 rodando `composer check` e `npm run build`, com ações fixadas por SHA. Workflow do Pages publicando `site/`. Página estática com os tokens de `site/tokens.css`, apontando para `site/midia/01-hoje.png`, `02-disponibilidade.png`, `03-reserva.png`, `04-vistoria.png`, `05-contrato.png`, `06-devolucao.png`, `07-multas.png`, `08-clientes.png` e `roteiro.mp4`, que T9 grava. Lista de primeiras tarefas com pelo menos 8 itens reais do "Fora da v1" e dos limites. Critérios 1, 27 e 28.

**Pontos que não podem faltar:**
- `bin/conferir-repo.sh` clona o repositório para um `mktemp`, roda `composer setup`, o seed de demonstração e `composer check`, sobe `php artisan locadora:servir --port=4203`, espera `/up` e a tela de login responderem e encerra o que abriu; confere os arquivos de comunidade, as seções "Vistoria pelo celular" e "Produção" no README, que o `.env.example` não liga depuração e que todo `src` e `href` local de `site/*.html` existe. Mídia ausente só avisa; com `EXIGIR_MIDIA=1` reprova.
- Sem e-mail do dono em arquivo. Contato de segurança e de conduta pelo relato privado do GitHub; registrar como dependente do dono.
- Nada no README ou na página promete o que está em "Fora da v1".

**Prova:** `python3 ../programa/bin/vez pesado 3 bash bin/conferir-repo.sh`

## T9. QA com prints e vídeo reais

**Papel:** qa · **Modelo:** sonnet · **Effort:** high · **Depende:** T8

**Arquivos:** `package.json` e `package-lock.json` (Playwright e axe como dependência de desenvolvimento, script `e2e`), `playwright.config.js`, `.env.e2e`, `tests/e2e/roteiro.spec.js`, `.gitignore`, `site/midia/*`, `docs/validacao.md`, `docs/checklist-testes.html`. Não altera código do produto: defeito vira item reprovado em `docs/validacao.md`.

**Resultado:** roteiro E2E sem janela (headless) contra o app servido por `php artisan locadora:servir` em `127.0.0.1:4200` com banco próprio e `DemoSeeder`: login, hoje, disponibilidade, reserva, retirada com fotos em 375 px, contrato em PDF, devolução com hora extra e avaria, multa ligada ao contrato, cliente com CPF mascarado, tentativa de reserva sobreposta recusada. Grava os 8 prints e o vídeo, converte para MP4 com `ffmpeg`, roda axe em cada tela e confere que nenhuma requisição saiu de `127.0.0.1`. `docs/validacao.md` traz os 28 critérios com comando, saída e estado. `docs/checklist-testes.html` é a mesma lista em página única para marcar.

**Pontos que não podem faltar:**
- Chromium instalado dentro do projeto: `PLAYWRIGHT_BROWSERS_PATH=0 npx playwright install chromium`. Nunca `--headed`; nada captura a tela do dono. Se algum passo exigir janela, use `python3 ../programa/bin/vez tela 1`.
- Mídia é do produto rodando, não montagem. Fotos de vistoria do roteiro são imagens geradas, mas em tamanho de celular: ao menos 4 JPEG de 4000 × 3000 com ruído, de 3 a 6 MB, e uma entre 7,5 e 8 MB. O roteiro confere o tamanho de cada arquivo antes de enviar e, depois, que as 4 aparecem na vistoria.
- O roteiro inclui carro atrasado: com uma locação do `DemoSeeder` vencida, a busca não oferece o veículo.
- Critério que não pôde ser executado entra como "não testado", com o motivo.

**Prova:** `python3 ../programa/bin/vez pesado 3 npm run e2e && test -s site/midia/roteiro.mp4 && test -s site/midia/01-hoje.png && EXIGIR_MIDIA=1 python3 ../programa/bin/vez pesado 3 bash bin/conferir-repo.sh`

---

## Riscos

1. Regra central sob disputa. Derrubado no protótipo com SQLite puro; falta provar por dentro do Laravel, primeira coisa de T1.
2. SQLite tem um escritor por vez. Serve uma unidade; não escala para vários servidores.
3. O gatilho compara datas como texto. Sem o `CHECK` de formato, uma data fora do padrão fura a regra.
4. Perder a `APP_KEY` torna CPF e CNH ilegíveis; trocá-la exige recalcular o índice de CPF.
5. Contrato e cláusula de privacidade são modelo, sem revisão jurídica.
6. Upload de foto pelo celular não foi testado em aparelho físico; HEIC não é aceito. O PHP padrão recusa foto acima de 2 MB: só `locadora:servir` ou PHP-FPM ajustado servem a vistoria.
7. O template vem com versões soltas, seed de senha fixa e MySQL no `.env`; T1 corrige os três.
8. O E2E baixa o Chromium (cerca de 150 MB). Sem rede, T9 registra o que não rodou.
9. T1 é grande: base, domínio, agenda, ocupação vencida, servidor com limites e primeira tela.
10. `locadora:servir` estende um método protegido do Laravel (`ServeCommand::serverCommand`). Se o framework mudar, `ServeLimitsTest` acusa.
11. A ocupação vencida vale no serviço, não no gatilho. Escrita direta no banco escapa dela, sem gravar sobreposição.
12. Produção com PHP-FPM, proxy HTTPS e `TRUSTED_PROXIES` está só documentada; não é testada nesta máquina.

## Fora da v1

Ver `docs/objetivo.md`.

## Depende do dono

- Publicar em `edsuuu/locadora`, ligar o GitHub Pages e o relato privado de vulnerabilidade.
- Nome definitivo do produto.
- Revisão jurídica do contrato e da cláusula de privacidade.
- Dados reais da locadora e do encarregado para o contrato.
- Canal de contato do código de conduta.
- Teste da vistoria em celular físico, pela rede local.
- Teste de produção com PHP-FPM e proxy HTTPS.

## Checklist

- [x] T1: reserva ponta a ponta; 8 processos, 1 vencedor; tabela de preço inteira; carro vencido recusado; `locadora:servir` aceita 9 MB
- [x] T2: tokens em AA, design system vivo, menu por `Route::has()`, fontes locais
- [x] T3: frota, tarifas, manutenção e multas; tarifa copiada na locação; multa durante atraso; acesso a tarifas
- [x] T4: CPF e CNH cifrados, máscara, registro de acesso, exportar, anonimizar sem sobra em `audits`, multa pendente bloqueia, papéis
- [x] T5: hoje, disponibilidade sem carro vencido, linha do tempo, reserva completa
- [x] T6: retirada com vistoria, uma foto por requisição, GD fora da transação, fotos sem EXIF, contrato em A4
- [x] T7: devolução, fechamento pela tabela, atraso sem sobreposição (reserva e manutenção), fim combinado preservado
- [x] T8: README do clone ao uso, celular e produção, licença, comunidade, CI, página
- [ ] T9: 28 critérios em `docs/validacao.md`, 8 prints e vídeo reais, fotos de 3 a 8 MB
