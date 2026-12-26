# fleetdue: arquitetura

Leia antes `docs/objetivo.md`. Código e identificadores em inglês; rotas, telas e documentação em português.

## Stack

Versões conferidas em 22/12/2026 (Packagist, npm) e resolvidas juntas com `composer update --dry-run` em PHP 8.4.20.

| Peça | Versão | Observação |
|---|---|---|
| PHP | 8.4 (local 8.4.20) | CI em 8.4 e 8.5. Extensões: `pdo_sqlite`, `gd`, `exif`, `intl`, `mbstring` |
| Laravel | 13.49.0 | série atual, com correções até 09/2027 |
| Livewire | 4.4.13 | componentes em classe + Blade, sem arquivo único |
| Fortify | 1.45.0 | login, 2FA, troca de senha |
| spatie/laravel-permission | 8.6.5 | papéis `Gerente` e `Atendente` |
| owen-it/laravel-auditing | 14.0.8 | trilha de alteração |
| Tailwind / Vite | 4.3.5 / 8.4.5 | `npm`, com `package-lock.json` |
| Pest / PHPUnit | 4.7.8 / 12.5.33 | mesma série do template |
| Larastan / Pint / Rector | 3.16.0 / 1.33.0 / 2.9.4 | PHPStan no nível máximo |
| SQLite | 3.54 (embutido no PHP) | WAL, índice parcial, gatilhos |
| Playwright / axe | `@playwright/test` 1.66.1, `@axe-core/playwright` 4.14.1 | roteiro gravado, regras e telas em `tests/e2e` |

Base: cópia de `../template-laravel` (do dono, MIT), sem `.git`, `.env`, `.idea`, `composer.lock`, `pnpm-lock.yaml`, `create-project.sh` e `README.md`.

## Vocabulário

| Na tela | No código | Tabela |
|---|---|---|
| Categoria | `Category` | `categories` |
| Faixa de tarifa | `RateTier` | `rate_tiers` |
| Veículo | `Vehicle` | `vehicles` |
| Cliente | `Customer` | `customers` |
| Locação (reserva, contrato) | `Rental` | `rentals` |
| Lançamento do fechamento | `RentalCharge` | `rental_charges` |
| Vistoria, foto | `Inspection`, `InspectionPhoto` | `inspections`, `inspection_photos` |
| Manutenção | `Maintenance` | `maintenances` |
| Multa de trânsito | `Fine` | `fines` |

Reserva e contrato são a mesma `Rental` em estados diferentes: `reserved` → `open` → `closed`, ou `cancelled`.

## Módulos

```
app/Domain/        PHP puro. Não importa Illuminate nem Carbon. Sem float.
  Money            centavos ↔ "R$ 1.234,56", por texto
  Period           [start, end) imutável: overlaps(), minutes()
  Cpf, Plate       normaliza, valida, mascara
  RentalPricing    price(RateSnapshot, minutos, km, oitavos faltantes, avarias) → linhas e total
  RateSnapshot     faixas + franquia de km + preço do km e do oitavo

app/Services/      casos de uso com transação. Só existe onde há regra.
  VehicleSchedule  única porta de escrita na agenda; consultas de livre/ocupado e de ocupação vencida
  RentalService    reserve, reschedule, swapVehicle, cancel, pickUp, close
  InspectionService  valida e regrava as fotos (GD) antes da transação; grava vistoria e linhas de foto
  MaintenanceService schedule, reschedule, complete, cancel
  FineService      registra multa e acha a locação responsável
  CustomerPrivacy  reveal (com registro), export, blockers, anonymize

app/Exceptions/    VehicleUnavailableException (conflito de agenda) e
                   OperationRefusedException (operação recusada por regra, com mensagem para a tela)

app/Models/        Eloquent: casts, relações, escopos. Sem regra de negócio.
app/Livewire/<Área>/   telas. Validam a entrada e chamam um serviço.
app/Console/Commands/  fleetdue:servir, fleetdue:criar-gerente, fleetdue:anonimizar-inativos
routes/areas/*.php     um arquivo de rotas por área, carregados por routes/web.php
resources/views/<área>/*.blade.php        página (layout + componente)
resources/views/livewire/<área>/*.blade.php  visão do componente
site/              página estática, tokens e design system vivo
```

Dependência aponta para dentro: Livewire → Services → Models e Domain. `Domain` não conhece ninguém. Não há interface nem repositório: existe um banco e uma implementação.

## Dados

Dinheiro: colunas `*_cents`, inteiro. Datas: texto `Y-m-d H:i:s` no fuso da locadora.

| Tabela | Colunas principais | Nasce em |
|---|---|---|
| `categories` | `name` único, `km_per_day` (nulo = livre), `extra_km_cents`, `fuel_eighth_cents` | T1 |
| `rate_tiers` | `category_id`, `min_days` ≥ 1, `daily_cents` > 0, único (`category_id`, `min_days`) | T1 |
| `vehicles` | `category_id`, `plate` única (7 caracteres, sem hífen), `brand`, `model`, `year`, `color`, `odometer_km`, `next_service_km` nulo, `active` | T1 |
| `customers` | `name`, `cpf` (cifrado), `cpf_hash` único, `cnh_number` (cifrado), `cnh_category`, `cnh_expires_on`, `birth_date`, `phone`, `email`, `anonymized_at` | T1 |
| `rentals` | `customer_id`, `vehicle_id`, `status`, `starts_at`, `ends_at`, `contracted_ends_at` nulo (fim combinado, gravado na retirada), `rate_snapshot` (JSON), `estimated_total_cents`, `total_cents` nulo, `created_by` | T1 |
| `maintenances` | `vehicle_id`, `starts_at`, `ends_at`, `kind`, `description`, `cost_cents` nulo, `odometer_km` nulo, `completed_at` nulo | T1 |
| `fines` | `vehicle_id`, `rental_id` nulo, `notice_number` único, `infraction_at`, `description`, `amount_cents`, `admin_fee_cents`, `due_on`, `status` (`pending`, `charged`, `paid`) | T1 (tabela e modelo; telas e serviço em T3) |
| `inspections` | `rental_id`, `kind` (`pickup`, `return`), único (`rental_id`, `kind`), `odometer_km`, `fuel_eighths` 0 a 8, `checklist` (JSON), `notes`, `user_id` | T6 |
| `inspection_photos` | `inspection_id`, `path`, `caption` | T6 |
| `rental_charges` | `rental_id`, `kind` (`daily`, `extra_hours`, `extra_km`, `fuel`, `damage`), `description`, `quantity`, `unit_cents`, `total_cents` | T7 |

Do template: `users`, papéis, `audits`, sessões, cache. Tabela ou coluna fora desta lista só com registro em `docs/decisoes.md`.

Veículo e cliente com histórico não são apagados: veículo fica `active = false`, cliente é anonimizado.

`starts_at` e `ends_at` são a ocupação real do veículo: `starts_at` vira o momento da retirada e `ends_at` o da devolução. `contracted_ends_at` guarda o fim combinado no contrato e não muda depois da retirada; `starts_at` também não muda depois dela. O contrato mostra `starts_at` a `contracted_ends_at`; o atraso cobrado é a diferença entre `contracted_ends_at` e `ends_at`.

`fines` nasce em T1 porque T3 (multas) e T4 (anonimização, que consulta multa pendente) rodam em paralelo.

Cancelar manutenção apaga a linha pelo modelo; o registro fica na auditoria.

## A regra central

Um veículo nunca tem duas ocupações no mesmo período. Ocupação é locação não cancelada ou manutenção.

Três travas, todas no banco, criadas na migration de T1:

1. **Gatilhos** `BEFORE INSERT` e `BEFORE UPDATE` em `rentals` e em `maintenances`. Cada um aborta com `RAISE(ABORT, 'vehicle_period_conflict')` se existir outra ocupação do mesmo veículo com `starts_at < NEW.ends_at AND ends_at > NEW.starts_at`. Em `rentals` o gatilho vale quando `NEW.status <> 'cancelled'`, então reativar uma cancelada também passa pela regra.
2. **Índice único parcial** `rentals(vehicle_id) WHERE status = 'open'`: um carro na rua por vez.
3. **`CHECK`** em toda coluna de período: `starts_at < ends_at` e `strftime('%Y-%m-%d %H:%M:%S', x) IS x`. A comparação do gatilho é de texto; o `CHECK` garante que só entra data no formato canônico.

O SQL do gatilho é um só, gerado para as duas tabelas pela migration.

`VehicleSchedule::write(Closure)` é a única porta de escrita: abre transação (`BEGIN IMMEDIATE`), roda a escrita e traduz o erro `vehicle_period_conflict` para `VehicleUnavailableException`. Antes de escrever, o serviço consulta os conflitos para dar mensagem útil ("ocupado por locação nº 12 de 10/01 10:00 a 12/01 10:00"). Para sobreposição entre períodos gravados, essa consulta é cortesia; quem garante é o gatilho.

Mudança de estado acontece dentro de `VehicleSchedule::write`: relê a locação do banco, confere o estado esperado (senão `OperationRefusedException`, "locação já retirada") e grava pelo modelo Eloquent. Como a transação é `IMMEDIATE`, a releitura já está serializada: clique duplo ou duas abas não fazem a mesma transição duas vezes. Gravar pelo modelo é o que faz a auditoria registrar a transição com os valores de antes e de depois; `UPDATE` pelo query builder não dispara evento e não seria auditado. Regra geral: escrita em modelo auditado é sempre pelo Eloquent; `DB::table` só em teste.

### Ocupação vencida

O gatilho compara períodos gravados. Ele não sabe que um carro não voltou: a locação `open` continua com o `ends_at` previsto até a devolução. Por isso `VehicleSchedule` tem uma segunda regra, que depende do relógio:

- **Vencida** é a locação `open` com `ends_at <= agora` e a manutenção sem `completed_at` com `ends_at <= agora`.
- Ocupação vencida ocupa o veículo por tempo indeterminado. `VehicleSchedule::conflicts(veículo, período, exceto)` é a consulta única de conflito e trata a vencida como sem fim. A busca de disponibilidade usa a mesma consulta; a linha do tempo desenha a vencida até o fim da janela.
- `reserve`, `reschedule`, `swapVehicle`, `pickUp` e `MaintenanceService::schedule` e `reschedule` chamam essa consulta dentro da transação `IMMEDIATE` e recusam com `VehicleUnavailableException`: "carro ainda não voltou (locação nº 12, prevista para 10/01 10:00)" ou "manutenção nº 3 não foi concluída". Aqui a consulta não é cortesia: é a regra.
- A saída é devolver o carro, ou concluir, remarcar ou cancelar a manutenção (a própria ocupação vencida entra como `exceto`). Não há prorrogação de locação na v1.

A regra fica no serviço e não no gatilho porque depende de "agora" no fuso da locadora, que o SQLite não conhece (`datetime('now', 'localtime')` usa o fuso do sistema). Um `INSERT` direto no banco consegue reservar um carro vencido para o futuro; não grava sobreposição, e a devolução atrasada passa pelo fluxo de realocar.

### Protótipo (22/12/2026, descartável, fora do repositório)

PHP 8.4.20 com PDO, SQLite 3.54.1, WAL, `busy_timeout` 5000. Esquema com os gatilhos, o índice parcial e os `CHECK` acima.

- 8 processos inserindo o mesmo veículo e período: 1 vencedor, 7 recusados.
- Mais 3.200 operações aleatórias em 8 processos (reserva, manutenção, mudança de período em transação com leitura antes, cancelamento, reativação): 608 aceitas, 2.600 recusadas, 0 erro de outro tipo. No fim: 0 sobreposição locação × locação, 0 locação × manutenção, 0 manutenção × manutenção, 0 veículo com duas abertas.
- A mesma carga com transação `DEFERRED` (padrão do Laravel): de 13 a 28 erros `database is locked` em três rodadas, sem violar a regra. Por isso `transaction_mode` é `IMMEDIATE`.
- `CHECK` de formato recusou `2027-01-10T10:00:00`, `2027-1-10 10:00` e `2027-02-30 10:00:00`.

Não testado no protótipo: o mesmo esquema por dentro do Laravel (migration, Eloquent, Livewire). É a primeira coisa que T1 prova.

## Fluxos

**Reservar.** Tela `Rentals\Create` valida cliente, veículo e período → `RentalService::reserve` → `VehicleSchedule::write`: confere conflitos, copia a tarifa da categoria para `rate_snapshot`, calcula `estimated_total_cents` com `RentalPricing`, insere `reserved` → gatilho → auditoria e log no canal `operacao` → aviso na tela.

**Retirar.** Tela `Pickup\Form`. As fotos sobem uma por requisição (campo de arquivo simples, sem `multiple`; cada foto escolhida entra na lista) e são conferidas na chegada: tipo real, tamanho e megapixels. Ao concluir:

1. Fora da transação: confere CNH (preenchida, não vencida, válida até o fim) e `InspectionService` regrava as fotos com GD na pasta privada.
2. Dentro de `VehicleSchedule::write`: grava a vistoria `pickup` e as linhas de foto, e `RentalService::pickUp` faz `starts_at = agora`, `contracted_ends_at = ends_at`, `status = open`.
3. Se a transação falhar, os arquivos regravados no passo 1 são apagados.

Dentro da transação só há `INSERT` e `UPDATE`; o trabalho de imagem fica fora para não segurar o único escritor do SQLite. Se o fim previsto já passou, `pickUp` recusa e a tela pede o novo fim, que passa pela mesma conferência de conflito. Se o carro anterior não voltou ou está em manutenção vencida, a retirada é recusada e a tela oferece trocar o veículo; o índice parcial é a última trava.

**Devolver.** Tela `Return\Form` → vistoria `return` (km ≥ km da retirada) e avarias, com as fotos tratadas como na retirada → `RentalService::close`: exige ao menos um minuto desde a retirada; `ends_at = agora` (encurta ou estica o período), `RentalPricing::price` com o tempo real, grava `rental_charges` e `total_cents`, `status = closed`, atualiza `vehicles.odometer_km`. `contracted_ends_at` não muda. Se esticar alcança outra ocupação, a tela lista todas as atingidas (`VehicleSchedule::reachedBy`) e pede uma decisão para cada: reserva troca de veículo ou é cancelada; manutenção é adiada para começar na devolução, com a mesma duração (várias ficam em cadeia), ou cancelada. `close` aplica as decisões e fecha na mesma transação, com um só "agora": resolver antes, em passo separado, deixaria a manutenção remarcada alguns segundos dentro do período que o fechamento grava. A conferência de ocupação vencida ignora a locação que está sendo fechada. O gatilho recusa o fechamento enquanto sobrar alguma ocupação atingida.

**Multa.** `FineService::register(placa, infraction_at, ...)` recusa data no futuro e procura a locação do veículo: `open` com `starts_at <= infraction_at` (o período segue aberto até a devolução, mesmo depois do fim previsto) ou `closed` com `starts_at <= infraction_at < ends_at`. Achou, liga `rental_id`. Não achou, a multa fica sem locação.

**Manutenção.** `MaintenanceService::schedule` e `reschedule` gravam pelo mesmo `VehicleSchedule::write`. Concluir grava custo, km e `completed_at`: antes do início é recusado ("a manutenção ainda não começou: cancele ou remarque"); durante, encurta `ends_at` para agora; depois do fim previsto, mantém `ends_at`.

## Preço

Uma função para estimativa e fechamento: `RentalPricing::price`. Estimar é fechar sem km, combustível e avarias.

1. `minutos` = duração. `dias_cheios = intdiv(minutos, 1440)`, `resto = minutos % 1440`.
2. Sem dia cheio: 1 diária, 0 hora extra.
3. `resto` ≤ tolerância (60 min): `dias_cheios` diárias, 0 hora extra.
4. Senão `horas = intdiv(resto + 59, 60)`. Com 6 ou mais, vira mais uma diária. Com menos, cobra `horas × intdiv(diária, 6)`.
5. Diária = `daily_cents` da faixa com maior `min_days` ≤ diárias.
6. Km excedente: `max(0, km − diárias × km_per_day) × extra_km_cents`. Categoria com km livre não cobra.
7. Combustível: `max(0, oitavos_na_retirada − oitavos_na_devolução) × fuel_eighth_cents`.
8. Avarias: valor informado pelo atendente, uma linha cada.
9. Total = soma das linhas.

Casos obrigatórios do teste. Faixas: 1+ dias a R$ 120,00; 7+ dias a R$ 100,00. Franquia 100 km/dia, R$ 1,50 por km, R$ 40,00 por oitavo.

| Uso | Resultado em centavos |
|---|---|
| 2 h | 1 × 12000 = 12000 |
| 2 d 0 h 40 | 2 × 12000 = 24000 |
| 2 d 1 h 01 | 24000 + 2 × 2000 = 28000 |
| 2 d 3 h | 24000 + 3 × 2000 = 30000 |
| 2 d 5 h 01 | 3 × 12000 = 36000 |
| 7 d | 7 × 10000 = 70000 |
| 2 d, 350 km | 24000 + 150 × 150 = 46500 |
| 2 d, combustível 8 → 5 | 24000 + 3 × 4000 = 36000 |
| 2 d, combustível 5 → 8 | 24000 |
| 2 d 3 h, 350 km, 8 → 5, avaria de 15000 | 30000 + 22500 + 12000 + 15000 = 79500 |
| diária 10000, 1 d 5 h | 10000 + 5 × 1666 = 18330 |

Tolerância e divisor da hora extra ficam em `config/fleetdue.php`.

## Decisões

| Decisão | Alternativa | Motivo |
|---|---|---|
| SQLite | PostgreSQL com `EXCLUDE USING gist`; MySQL | Quem segue o README não instala banco. Uma unidade com poucos atendentes cabe num escritor por vez. Docker está parado nesta máquina, então PostgreSQL não seria provado aqui. Saída: no PostgreSQL os gatilhos viram uma restrição `EXCLUDE` |
| Regra central em gatilho | Só checar na aplicação com trava; tabela separada de ocupações | A aplicação sozinha falha no primeiro caminho esquecido. Tabela separada duplica o período e pode divergir. O gatilho fica em cima do dado verdadeiro |
| `BEGIN IMMEDIATE` | `DEFERRED` com nova tentativa | O protótipo mostrou `database is locked` com `DEFERRED`. `IMMEDIATE` espera a vez em vez de falhar |
| Reserva e contrato numa entidade | `Reservation` e `Contract` | É o mesmo compromisso mudando de estado. Uma tabela, um gatilho |
| Período real em `starts_at`/`ends_at`, fim combinado em `contracted_ends_at` | Colunas `picked_up_at` e `returned_at`; deixar o previsto só na auditoria | A agenda precisa do período real para liberar o carro. O combinado precisa estar na própria locação para reabrir o contrato e provar o atraso cobrado. Uma coluna basta: o início não muda depois da retirada |
| Transição de estado pelo Eloquent, com releitura dentro da transação `IMMEDIATE` | `UPDATE ... WHERE status = ?` pelo query builder | O query builder não dispara evento e a auditoria não registraria a transição. A transação `IMMEDIATE` já serializa a releitura |
| Ocupação vencida tratada no serviço | Colocar no gatilho; não tratar | Depende de "agora" no fuso da locadora. Sem a regra, carro atrasado aparece livre e é prometido a outro cliente |
| Todos os campos pessoais de `Customer` fora da auditoria | Auditar e apagar as linhas ao anonimizar | Dado que nunca entra na trilha não precisa ser limpo depois nem pode ser esquecido. Perde-se o "de/para" de telefone e e-mail; fica quem alterou e quando |
| `fleetdue:servir`, que estende o `serve` do Laravel com os limites de envio | `php artisan serve`; script do Composer com `php -S` | O `serve` sobe um processo filho sem repassar `-d`; conferido em `ServeCommand::serverCommand`. Estender mantém `--host` e `--port` e os limites saem de `config/fleetdue.php` |
| Uma foto por requisição | Enviar todas juntas | O Livewire manda todos os arquivos escolhidos num só POST; 4 fotos de celular passam de qualquer `post_max_size` razoável. Uma por vez precisa de 12 MB |
| Datas no fuso da locadora (`APP_TIMEZONE`, padrão `America/Sao_Paulo`) | Guardar em UTC e converter em cada tela | Uma unidade, sem horário de verão desde 2019. Teto: operação em dois fusos ou volta do horário de verão pede migrar para UTC |
| Centavos em `int`, sem biblioteca | `brick/money` | Uma moeda, soma e multiplicação por inteiro. A conversão de texto é uma classe pequena com teste |
| Tarifa copiada para a locação | Ler a tarifa atual no fechamento | Preço combinado não muda depois |
| `encrypted` do Laravel + índice cego HMAC-SHA256 | Cifrar o arquivo do banco; texto puro | Protege cópia do banco e backup, e ainda permite busca exata e unicidade por CPF |
| Foto regravada com GD | `intervention/image`; guardar o original | GD já está no PHP. Regravar tira EXIF e limita tamanho. Original guardaria localização do GPS |
| Contrato em HTML com CSS de impressão | `dompdf` | O navegador já imprime e salva PDF |
| Papéis com spatie | Coluna `role` em `users` | Já vem no template com seed e trait. Menos mudança |
| CNH: 11 dígitos, sem dígito verificador | Validar o dígito | A regra oficial tem casos-limite; recusar CNH válida no balcão é pior que aceitar número errado, que o atendente confere no documento |
| Atraso obriga realocar a reserva seguinte | Aceitar sobreposição "porque aconteceu" | A regra central não tem exceção. O carro não está no pátio; a reserva precisa de outro |
| Rotas por área em `routes/areas/*.php` e menu "Cadastros" com `Route::has()` | Um `web.php` e um menu editados por todos | Tarefas paralelas não tocam o mesmo arquivo; o item aparece quando a rota existe |
| Tokens num arquivo só, `site/tokens.css`, importado pelo app | Tokens no Tailwind e cópia no site | Página sem build e app usam a mesma fonte |
| Playwright direto no E2E | Plugin de navegador do Pest | Vídeo e PDF garantidos pela API do Playwright |
| Pest 4.7 | Pest 5.5 | Série em que os testes do template rodam. Trocar não entrega critério |
| `npm` | `pnpm` do template | Vem com o Node; uma ferramenta a menos no README |
| Sem fila e sem e-mail | Avisos assíncronos | Nenhum critério da v1 precisa |

## Segurança

- **Entrada.** Toda propriedade pública de componente Livewire é dado do usuário: valida dentro da ação. Placa, CPF, datas e dinheiro passam pelos objetos de `Domain`.
- **Autorização.** Fortify com limite de tentativas e 2FA opcional. Cadastro público e verificação de e-mail desligados; contas são criadas pelo gerente. Redefinição de senha por e-mail só funciona com SMTP configurado; o gerente também define senha nova. Papéis `Gerente` e `Atendente`. Gates `manage-rates`, `manage-users`, `manage-personal-data`, `viewLogViewer`, todos do gerente, definidos em T1. Cada ação Livewire restrita chama `Gate::authorize`; esconder o botão não conta.
- **Primeiro acesso.** `php artisan fleetdue:criar-gerente` pergunta nome, e-mail e senha. O seed do template com senha fixa sai. `DemoSeeder` cria usuários de demonstração e se recusa a rodar em produção.
- **Fotos.** Tipo real conferido, até 8 MB, até 12 por vistoria, até 50 megapixels antes de decodificar, regravadas em JPEG com nome aleatório em `storage/app/private/inspections/`. Servidas por rota autenticada com `Cache-Control: private`. A lista de fotos pendentes no componente é `#[Locked]`: o navegador não escolhe caminho de arquivo.
- **Limites do PHP.** A vistoria precisa de `upload_max_filesize` ≥ 10M, `post_max_size` ≥ 12M e `memory_limit` ≥ 512M; o padrão do PHP é 2M, 8M e 128M. `fleetdue:servir` sobe o servidor com esses valores, calculados de `max_photo_kb`. Em PHP-FPM os mesmos três valores vão no `php.ini` ou no pool, e o proxy precisa aceitar corpo de 12 MB. `InspectionService::serverLimitProblem()` compara `ini_get` com a configuração; a tela de vistoria mostra o aviso antes do envio e trata o evento `livewire-upload-error` com mensagem clara.
- **Segredos.** `.env` fora do Git. `.env.testing` e `.env.e2e` só têm chave de teste. Perder `APP_KEY` torna CPF e CNH ilegíveis: o README manda guardar a chave fora do backup do banco.
- **Produção.** O `.env.example` já sai com `APP_DEBUG=false` e `DEBUGBAR_ENABLED=false`; quem desenvolve liga os dois (`CONTRIBUTING.md`). Em produção: `APP_ENV=production`, HTTPS pelo proxy de quem hospeda, `SESSION_SECURE_COOKIE=true` e `TRUSTED_PROXIES` com o endereço do proxy (sem isso o Laravel não enxerga o HTTPS e a URL assinada do envio de fotos falha). Sem `SESSION_SECURE_COOKIE`, o cookie é `secure` só quando a requisição é HTTPS, o que permite o uso por HTTP na rede local. Visualizador de logs só para gerente.
- **Celular na rede local.** `php artisan fleetdue:servir --host=0.0.0.0` e o endereço `http://IP-do-computador:8000` no celular, só em rede de confiança e com depuração desligada. O campo de arquivo com `capture` não exige HTTPS.
- **Sem terceiros.** Fontes e scripts servidos pelo próprio app. Se o plugin de fontes do Vite apontar para CDN em tempo de execução, as fontes (OFL) entram em `resources/fonts`.

### Dados pessoais

| Princípio | Como |
|---|---|
| Minimização | Só o que o contrato e a indicação de condutor exigem: nome, CPF, CNH (número, categoria, validade), nascimento, telefone, e-mail. Sem endereço, sem foto de documento |
| Base | Execução de contrato e obrigação legal (indicação do condutor em multa). Declarado na cláusula de privacidade do contrato, com contato do encarregado vindo de `config/fleetdue.php` |
| Cifra | `cpf` e `cnh_number` com cast `encrypted`. `cpf_hash = hash_hmac('sha256', dígitos, APP_KEY)` para busca e unicidade. Teto: trocar `APP_KEY` exige recalcular `cpf_hash`; comando fica para depois da v1 |
| Exposição | Máscara em listas. Dado completo só na ficha e no contrato, e cada abertura grava usuário, cliente e hora no canal `lgpd` (arquivo diário, 180 dias) |
| Vazamento por descuido | Todo campo pessoal de `Customer` fica fora da auditoria (`$auditExclude`): `name`, `cpf`, `cpf_hash`, `cnh_number`, `cnh_category`, `cnh_expires_on`, `birth_date`, `phone`, `email`. A trilha guarda quem alterou o cliente e quando, sem valores. CPF e CNH também ficam fora dos logs e das URLs; busca por CPF vai no corpo da requisição |
| Titular | Exportação em JSON e anonimização pelo gerente. Anonimizar troca nome por "Cliente anonimizado", zera CPF, CNH, nascimento, telefone e e-mail, marca `anonymized_at` e registra no canal `lgpd` quem anonimizou qual id. Como a auditoria nunca recebeu esses campos, não sobra cópia em `audits`. `CustomerPrivacy::blockers` devolve os motivos de recusa: reserva, locação em aberto ou multa `pending` ligada a locação do cliente (a indicação do condutor ainda depende do CPF e da CNH) |
| Retenção | `fleetdue:anonimizar-inativos --anos=5` anonimiza quem não tem locação há N anos, usa o mesmo `blockers` da anonimização manual e apaga as fotos dessas locações. Agendar no cron é escolha da locadora |
| Demonstração | Nomes fictícios e CPFs gerados por algoritmo no seeder. Nenhum dado de pessoa real no repositório |

A auditoria guarda IP e navegador do funcionário que alterou um registro. Fica restrita ao gerente.

## Falhas

| Falha | Resposta |
|---|---|
| Dois atendentes reservam o mesmo carro juntos | Um grava; o outro recebe "veículo ocupado" com o período em conflito |
| Banco ocupado por outro escritor | Espera até 5 s (`busy_timeout`); passou disso, erro com log e mensagem para tentar de novo. A sessão fica em arquivo, porque gravá-la no mesmo banco falharia em seguida |
| Envio de foto cai no meio | Nada é gravado; a vistoria continua na tela com o que já foi preenchido e as fotos já enviadas |
| Limite de envio do PHP menor que o da aplicação | Aviso na tela de vistoria antes de fotografar, com o comando certo; envio recusado mostra mensagem clara, não tela em branco |
| Banco falha depois de gravar arquivos de foto | Transação desfeita e arquivos apagados |
| Foto enorme ou falsa | Recusada antes de decodificar |
| Foto de celular deitada | Orientação do EXIF aplicada antes de regravar |
| Quilometragem menor que a anterior | Recusada na vistoria |
| CNH vence durante a locação | Retirada recusada |
| Cliente devolve atrasado sobre a reserva ou manutenção seguinte | Fechamento só com decisão para cada ocupação atingida, aplicada na mesma transação: reserva troca de veículo ou é cancelada; manutenção é adiada para a devolução ou cancelada |
| Carro atrasado na rua, ou manutenção vencida sem conclusão | Veículo fora da busca; reserva, mudança de período, troca e retirada recusadas com "carro ainda não voltou" ou "manutenção não concluída" |
| Carro reservado ainda não voltou | Retirada recusada; a tela oferece troca de veículo da mesma categoria |
| Reserva retirada depois do fim previsto | Retirada recusada com pedido de novo fim na mesma tela |
| Devolução no mesmo minuto da retirada | Recusada: "a devolução exige ao menos um minuto depois da retirada" |
| Concluir manutenção antes do início | Recusada: "a manutenção ainda não começou: cancele ou remarque" |
| Multa de infração depois do fim previsto, carro ainda na rua | Ligada à locação em aberto |
| Cliente com multa pendente pede exclusão | Anonimização recusada com o motivo, na tela e no comando |
| Reserva nunca retirada | Aparece em "não retiradas" no painel até ser cancelada |
| Tarifa alterada depois da reserva | Vale a cópia da locação |
| Multa de data sem locação | Fica sem responsável, visível na lista |
| `APP_KEY` perdida | CPF e CNH ilegíveis. Sem recuperação; por isso o aviso no README |
| Escrita no banco falha | `try/catch`, log no canal `operacao` com a exceção e sem dado pessoal, aviso na tela |

## Tela

### Direção

"Balcão e pátio". Ferramenta de trabalho: densa, calma, legível de pé no balcão e ao sol no pátio. Três fontes de linguagem, sem copiar nenhuma:

- **Placa Mercosul**: faixa azul, caracteres monoespaçados escuros em fundo claro. Vira o componente de placa e o azul da marca.
- **Sinalização viária**: amarelo só para o que pede atenção agora. A linha de "agora" na linha do tempo e o "due" da assinatura usam esse amarelo.
- **Quadro de chaves**: uma linha por veículo, o tempo na horizontal. Vira a linha do tempo, que é a tela-assinatura.

Sem gradiente, sem sombra, sem ilustração genérica, sem emoji. Estado nunca só por cor: todo selo tem texto, e na linha do tempo manutenção é hachurada e atraso é amarelo com contorno.

T2 segue a skill `front-end-design-system`: anota de 2 a 4 referências reais em `docs/referencias.md`, monta `site/design-system.html` e só então estiliza as telas. Pode ajustar valores abaixo se o teste de contraste continuar passando, com registro em `docs/decisoes.md`.

### Casca

Não há barra lateral. A tela tem duas partes, uma em cima da outra, e as duas usam a largura inteira da janela:

- **Faixa do balcão** (`x-counter`, `App\View\Components\Counter`): é o menu. A marca leva a `/hoje`; os sete contadores levam a `/hoje?lista=<chave>`; "Nova reserva" é o botão; "Cadastros" abre Clientes, Tarifas, Usuários, Configurações e Sair. Tarifas e Usuários só para quem tem a permissão. Em 1280 px ou mais fica numa linha; de 768 a 1279 px, em duas; no celular, os contadores ficam em duas colunas no painel e viram o link "Balcão" nas outras telas.
- **Painel** (`/hoje`): em cima, a linha do tempo da frota, de borda a borda; embaixo, o detalhe do que foi tocado: a lista do contador (`?lista=`), as ocupações do carro (`?carro=`) ou, sem escolha, o que pede atenção. Com 1024 px de largura e 720 px de altura ou mais, a linha do tempo fica presa e sobram ao menos 14rem para o detalhe.
- **Ficha, retirada e devolução**: abrem com a faixa do carro, a mesma linha do tempo com uma linha só, e a barra da locação marcada com `aria-current`. O resto usa `.sheet`, duas metades a partir de 1024 px.
- **Régua da hora** (`.timeline-scrub`): `input` de faixa, passo de 1 h. Marca em amarelo o que vence até a hora escolhida. Não consulta nem grava nada: estado e contadores continuam os do banco.
- **Entrada e erro**: uma placa, com a faixa azul e os campos.

Os motivos e a tabela "para onde foi cada item do menu" estão em [`decisoes.md`](decisoes.md), na seção "Painel novo".

### Tokens

Fonte única: `site/tokens.css`. Contraste calculado no planejamento (WCAG 2.x).

| Token | Claro | Escuro | Uso | Contraste claro / escuro |
|---|---|---|---|---|
| `--color-paper` | `#f8f9fa` | `#101418` | fundo da página | |
| `--color-surface` | `#ffffff` | `#171c21` | tabela, campo, menu | |
| `--color-ink` | `#15191c` | `#e9edf1` | texto | 16,8 no papel / 14,6 na superfície |
| `--color-ink-soft` | `#4a5560` | `#a7b0ba` | texto secundário | 7,2 no papel / 7,8 na superfície |
| `--color-line` | `#c9ced4` | `#2b323a` | divisória decorativa | |
| `--color-field-border` | `ink-soft` | `ink-soft` | borda de campo | 7,2 no papel / 7,8 na superfície |
| `--color-plate` | `#0a3d91` | `#8fb4ff` | ação principal, link, foco | 9,5 no papel / 8,3 na superfície |
| `--color-on-plate` | `#ffffff` | `#0b1220` | texto sobre `plate` | 10,1 / 9,0 |
| `--color-signal` | `#f2b705` | `#f2b705` | passou da hora, com texto e contorno de 2 px em `on-signal` `#15191c` | texto 9,7; sozinho no papel, 1,7 / 10,2 |
| `--color-danger` | `#b3261e` | `#f7b0a9` | erro, recusa, ação destrutiva; aviso de erro em `danger-bg` `#fde4e1` / `#3d1512` | 6,2 no papel / 9,6 na superfície |

Estados, texto sobre fundo:

| Estado | Claro | Escuro | Contraste claro / escuro |
|---|---|---|---|
| `reserved` (reservado) | `#0a3d91` em `#dde8f8` | `#b3ccf7` em `#14274a` | 8,1 / 9,1 |
| `open` (na rua) | `#14532d` em `#dcf2e3` | `#8fe0ab` em `#12301d` | 7,8 / 9,2 |
| `maintenance` | `#7a3d00` em `#fdebc8` | `#f7cf8a` em `#3a2606` | 7,2 / 9,8 |
| `late` (atrasado) | `#15191c` em `#f2b705`, contorno de 2 px | igual | 9,7 / 9,7 |
| `closed`, `cancelled` | `#454c52` em `#e7e7e7` | `#c9ced2` em `#2a2f33` | 7,0 / 8,5 |

| Grupo | Valores |
|---|---|
| Fonte | `--font-ui`: Overpass 400, 700, 800, na tela inteira. `--font-mono`: Overpass Mono 400, 500, para placa, número de contrato, datas e dinheiro. Número alinhado usa `tabular-nums`. As duas são OFL e estão em `site/fonts/` |
| Tamanho | 14 (rótulo de coluna e selo), 16 (texto, em qualquer largura), 20 (contador e subtítulo), 28 px (título). Altura de linha 1,45 no texto e 1,2 em título |
| Espaço | 4, 8, 12, 16, 24, 32, 48 px |
| Raio | 3 (barra, selo, campo, botão), 6 (placa, cartão) |
| Borda e sombra | `--stroke`, 1,5 px. Nenhuma sombra: menu, diálogo e aviso têm a borda na cor do texto |
| Movimento | `--dur-fast` 120 ms, `--dur` 200 ms, `--ease` `cubic-bezier(.2, .7, .2, 1)`. Com `prefers-reduced-motion: reduce`, duração 0 e sem deslocamento |
| Foco | contorno de 2 px em `--color-plate`, afastado 2 px, em todo elemento focável |
| Toque | 44 px de altura em todo controle, com mouse ou toque; linha de carro com 40 px com mouse e 48 px com toque |
| Larguras | Quebras em 768, 1024 e 1280 px; conferidas em 320, 375, 768, 1024, 1280, 1440 e 1920. Retirada e devolução são pensadas primeiro em 375 |

### Componentes

`x-plate` (placa), `x-status` (selo de estado), `x-money`, `x-fuel` (8 segmentos, mostra e edita), `x-page-header`, `x-table`, `x-empty`, formulários e aviso do template, `x-timeline` (T5), grade de fotos (T6). A marca é `x-app-logo-icon`; a assinatura (`.sign`) é usada só na página do projeto. A régua da hora (`.timeline-scrub`) está na página e na linha do tempo do sistema. Tema claro e escuro pelo seletor que o template já tem.

### Telas e rotas

| Rota | Nome | Tarefa |
|---|---|---|
| `/hoje` | `today` | T5 |
| `/disponibilidade` | `availability` | T5 |
| `/locacoes`, `/locacoes/nova`, `/locacoes/{rental}` | `rentals.index`, `rentals.create`, `rentals.show` | T1 mínimo, T5 completo |
| `/locacoes/{rental}/retirada`, `/locacoes/{rental}/contrato` | `rentals.pickup`, `rentals.contract` | T6 |
| `/fotos/{photo}` | `photos.show` | T6 |
| `/locacoes/{rental}/devolucao` | `rentals.return` | T7 |
| `/frota`, `/tarifas`, `/manutencoes`, `/multas` | `fleet.index`, `rates.index`, `maintenances.index`, `fines.index` | T3 |
| `/clientes`, `/clientes/{customer}`, `/usuarios` | `customers.index`, `customers.show`, `users.index` | T4 |

Rota de tela é `Route::view()` para uma Blade que monta o layout e o componente. Texto de tela nova vai direto em português na Blade; `lang/` fica só com o que o template já traduz.

## Configuração

`config/fleetdue.php`, criado inteiro em T1 e lido do `.env`: `company.name`, `company.document`, `company.address`, `company.phone`, `privacy.contact`, `late_tolerance_minutes` (60), `extra_hour_divisor` (6), `min_inspection_photos` (4), `max_photos` (12), `max_photo_kb` (8192), `photo_max_side` (1600), `max_photo_megapixels` (50), `retention_years` (5), `fine_admin_fee_cents` (0), `timeline_days` (14). `fleetdue:servir` calcula os limites do PHP a partir de `max_photo_kb`: envio = foto + 2 MB, POST = foto + 4 MB, memória 512M.

Banco em `config/database.php`: `journal_mode` WAL, `busy_timeout` 5000, `synchronous` NORMAL, `transaction_mode` IMMEDIATE, chaves estrangeiras ligadas.

## Limites conhecidos da v1

- Um escritor por vez no SQLite: serve uma unidade; não escala para vários servidores de aplicação.
- Backup é copiar o arquivo do banco (com `sqlite3 .backup`) e `storage/app/private`. Não há rotina automática.
- Sem recebimentos: o sistema diz quanto é devido, não quanto foi pago.
- Linha do tempo de 14 dias, sem arrastar para editar.
- Sem prorrogação de contrato em aberto: carro que passa do fim previsto fica fora da busca até a devolução.
- `fleetdue:servir` é o servidor embutido do PHP, uma requisição por vez. Produção com PHP-FPM e proxy HTTPS está descrita no README e não foi testada nesta máquina.
- A memória do GD foi medida com a libgd do sistema (Homebrew), que não conta no `memory_limit`. Em PHP com GD embutido ela conta; por isso os 512M, não testados nesse tipo de build.
- Foto regravada antes de uma transação que falha é apagada; se o processo morrer entre os dois passos, o arquivo fica órfão na pasta privada.
- E2E roda só localmente; o CI roda análise estática, estilo, testes e build.
