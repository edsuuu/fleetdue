# fleetdue

Controle de uma locadora de veículos pequena, da reserva à devolução. Uma unidade, frota de até umas 200 unidades, instalada no computador ou servidor da própria locadora. Licença MIT.

[Página do projeto](https://edsuuu.github.io/fleetdue/) | [English](README.en.md)

![Tela inicial: a faixa de contadores no alto, a linha do tempo da frota e, embaixo, o que pede atenção](site/midia/01-hoje.png)

- Tela inicial com a frota inteira numa linha do tempo de 14 dias. A faixa do alto é o menu: tocar num contador (retiradas, devoluções, atrasadas, não retiradas, oficina, revisões, multas) deixa na linha do tempo só os carros dele e abre a lista embaixo.
- Régua da hora: ande com ela para ver o que vence até lá.
- Busca de carro livre por período, com valor estimado.
- Reserva que o banco não deixa sobrepor: o mesmo carro nunca fica com duas ocupações no mesmo horário.
- Retirada e devolução pelo celular, com quilometragem, combustível, itens e fotos.
- Contrato para imprimir e fechamento com diárias, horas extras, quilômetros, combustível e avarias.
- Multas de trânsito ligadas ao contrato pela data da infração, manutenção e revisão por quilometragem.
- CPF e CNH cifrados no banco, registro de quem abriu o dado, exportação e anonimização.

## Usar

Precisa de PHP 8.4 ou 8.5 (com `pdo_sqlite`, `gd`, `exif`, `intl` e `mbstring`), Composer 2, Node 22 ou mais novo e Git. O banco é um arquivo SQLite; nenhum outro serviço é instalado.

```bash
git clone https://github.com/edsuuu/fleetdue.git
cd fleetdue
composer setup
php artisan db:seed --class=DemoSeeder
php artisan fleetdue:servir
```

Abra `http://localhost:8000`. A demonstração cria dados inventados e duas contas, as duas com a senha `demonstracao`:

- `gerente@example.com`: tudo, inclusive tarifas, usuários, exportação, anonimização e logs.
- `atendente@example.com`: reserva, retirada, devolução, clientes, frota, manutenção e multas.

Use `fleetdue:servir`, não `php artisan serve`. O PHP padrão recusa arquivo acima de 2 MB, e as fotos da vistoria passam disso.

### Começar de verdade

Pule o `db:seed`. Preencha no `.env` os dados que saem no contrato (`FLEETDUE_NAME`, `FLEETDUE_DOCUMENT`, `FLEETDUE_ADDRESS`, `FLEETDUE_PHONE` e `FLEETDUE_PRIVACY_CONTACT`) e crie a primeira conta:

```bash
php artisan fleetdue:criar-gerente
```

Depois, no sistema: cadastre as categorias em **Tarifas**, os carros em **Frota**, o cliente em **Clientes** e faça a primeira reserva. Se já rodou a demonstração e quer começar do zero, apague `database/database.sqlite*` e `storage/app/private`, e rode `php artisan migrate --seed`.

### Outros ajustes

No `.env`, todos opcionais:

| Variável | Padrão | O que muda |
|---|---|---|
| `FLEETDUE_LATE_TOLERANCE_MINUTES` | 60 | tolerância antes de cobrar hora extra |
| `FLEETDUE_EXTRA_HOUR_DIVISOR` | 6 | cada hora extra custa 1/6 da diária; a sexta vira diária |
| `FLEETDUE_MIN_INSPECTION_PHOTOS` | 4 | mínimo de fotos por vistoria |
| `FLEETDUE_MAX_PHOTO_KB` | 8192 | tamanho máximo de cada foto |
| `FLEETDUE_RETENTION_YEARS` | 5 | anos sem locação antes de anonimizar |
| `FLEETDUE_FINE_ADMIN_FEE_CENTS` | 0 | taxa administrativa de multa, em centavos |

A anonimização por tempo não roda sozinha. Chame quando quiser, ou pelo cron:

```bash
php artisan fleetdue:anonimizar-inativos
```

## Vistoria pelo celular

Para fotografar o carro no pátio, o celular precisa alcançar o computador pela mesma rede Wi-Fi.

```bash
php artisan fleetdue:servir --host=0.0.0.0
```

Descubra o endereço do computador na rede (`ipconfig getifaddr en0` no macOS, `hostname -I` no Linux, `ipconfig` no Windows) e abra no celular `http://ENDEREÇO:8000`, por exemplo `http://192.168.0.10:8000`. Entre com sua conta, abra a locação e toque em retirada ou devolução: o campo de foto chama a câmera.

Faça isso **só em rede de confiança**. O acesso é por HTTP, sem criptografia, e qualquer pessoa na rede vê a tela de login e pode observar o tráfego. Não use em Wi-Fi aberto ou de visitantes. Se o celular não conectar, confira o firewall do computador e se o roteador isola os aparelhos.

## Produção

O `fleetdue:servir` atende uma requisição por vez. Com vários atendentes, ou acesso de fora, use PHP-FPM atrás de um servidor web com HTTPS. A raiz pública é a pasta `public/`; `storage/`, `bootstrap/cache/` e `database/` precisam de escrita pelo usuário do PHP.

```bash
composer install --no-dev --optimize-autoloader
cp .env.example .env              # só na primeira vez
php artisan key:generate          # só na primeira vez: trocar a chave torna CPF e CNH ilegíveis
```

Agora edite o `.env`, **antes** dos comandos seguintes. Sem `APP_ENV=production`, a primeira conta aceita senha fraca e os dados de demonstração não são recusados.

```ini
APP_ENV=production
APP_DEBUG=false
DEBUGBAR_ENABLED=false
APP_URL=https://fleetdue.example.com
SESSION_SECURE_COOKIE=true
# Endereço do proxy que entrega o HTTPS, se houver um na frente.
TRUSTED_PROXIES=127.0.0.1
```

Depois, o restante:

```bash
npm ci && npm run build
php artisan migrate --seed --force
php artisan fleetdue:criar-gerente
php artisan optimize
```

O `optimize` grava a configuração em cache. Toda mudança no `.env` em produção pede `php artisan optimize` de novo.

Limites para as fotos, no PHP-FPM:

```ini
upload_max_filesize = 10M
post_max_size = 12M
memory_limit = 512M
```

E no proxy ou servidor web, corpo de pelo menos 12 MB (no nginx, `client_max_body_size 12m;`).

Em produção a senha de conta nova exige 12 caracteres com maiúscula, minúscula, número e símbolo, e é consultada no serviço Have I Been Pwned (só um pedaço do resumo da senha sai do servidor).

## Backup

São três coisas, e as três são necessárias:

1. O banco: `database/database.sqlite`. Com o sistema parado, copie `database/database.sqlite*`. Com ele no ar, use `sqlite3 database/database.sqlite ".backup 'copia.sqlite'"`; copiar o arquivo direto pode gerar uma cópia quebrada.
2. As fotos: `storage/app/private`.
3. A `APP_KEY` do `.env`, **guardada em lugar separado** do banco. Sem ela, CPF e CNH ficam ilegíveis. Com ela junto do banco, quem levar a cópia lê tudo.

## Limites conhecidos

- O sistema calcula o que o cliente deve e não registra pagamento.
- Não há prorrogação de contrato em aberto. Carro que passa do fim previsto fica como atrasado e fora de qualquer reserva até a devolução.
- O texto do contrato e a cláusula de privacidade são modelo, sem revisão jurídica. O sistema ajuda a cumprir a LGPD; não substitui o encarregado.
- Foto HEIC não é aceita. A orientação da foto só é corrigida em JPEG.
- Vistoria não testada em celular físico nem com câmera real. Telas testadas em Chromium, Firefox e WebKit, de 320 a 1920 px; não testadas no Safari de verdade nem com leitor de tela.
- PHP-FPM, proxy HTTPS e `TRUSTED_PROXIES` estão descritos acima e não foram testados.
- Impressão do contrato conferida em PDF pelo Chromium, não em papel. O rodapé com rubricas e número da página depende de `@page` com caixas de margem; em navegador sem esse recurso ele não sai.
- Anonimizar limpa o banco atual, não as cópias de segurança antigas.
- Uma unidade, uma empresa, sem portal para o cliente, sem aviso por e-mail ou mensagem, só em português.

## Desenvolver

```bash
composer check                   # análise estática, estilo e testes
npx playwright install && npm run e2e  # telas em três motores, regras e roteiro; precisa de ffmpeg
bash bin/conferir-repo.sh        # clone limpo, instalação, testes, servidor, login e histórico
```

O CI roda o mesmo em cada envio para a `main` e para `work/**`: `composer check` em PHP 8.4 e 8.5 e, no job `telas`, cada tela em Chromium, Firefox e WebKit, em sete larguras de 320 a 1920 px. As fotos ficam 14 dias no artefato `telas`. Num fork, sem abrir navegador na sua máquina:

```bash
gh workflow run ci.yml --ref <branch>                               # tudo, mais os prints e o vídeo da página no artefato midia
gh workflow run ci.yml --ref <branch> -f testes="telas -g painel"   # só os casos com esse nome
```

O design system, com tokens e componentes funcionando, está em `site/design-system.html`.

O objetivo, a arquitetura, o plano e as decisões estão em [`docs/`](docs/). Para contribuir, leia o [CONTRIBUTING](CONTRIBUTING.md).
