#!/usr/bin/env bash
# Confere o repositório como quem chega agora: clona o que está commitado, instala, testa,
# sobe o servidor e entra no sistema. Precisa de PHP 8.4, Composer 2, Node 22, git e curl.
#   PORTA=4583       porta do servidor de conferência
#   EXIGIR_MIDIA=1   reprova se faltar print ou vídeo da página
set -euo pipefail

raiz=$(cd "$(dirname "$0")/.." && pwd)
porta=${PORTA:-4583}
url="http://127.0.0.1:$porta"
base=/tmp
[ -d /private/tmp ] && base=/private/tmp
tmp=$(mktemp -d "$base/fleetdue-XXXXXX")
servidor=''

encerrar() {
    if [ -n "$servidor" ]; then
        # O fleetdue:servir sobe o PHP num processo filho; sem isto ele fica órfão.
        pkill -P "$servidor" 2>/dev/null || true
        kill "$servidor" 2>/dev/null || true
        wait "$servidor" 2>/dev/null || true
    fi
    rm -rf "$tmp"
}
trap encerrar EXIT
trap 'exit 130' INT TERM

falhar() {
    echo "REPROVADO: $*" >&2
    exit 1
}

passo() {
    echo "== $*"
}

passo 'clone limpo do que está commitado'
if [ -n "$(git -C "$raiz" status --porcelain)" ]; then
    echo 'aviso: há mudanças sem commit; elas não entram nesta conferência'
fi
git clone --quiet "$raiz" "$tmp/repo"
cd "$tmp/repo"

passo 'arquivos de comunidade e README'
for arquivo in LICENSE CONTRIBUTING.md CODE_OF_CONDUCT.md SECURITY.md README.md README.en.md \
    docs/primeiras-tarefas.md .github/PULL_REQUEST_TEMPLATE.md .github/ISSUE_TEMPLATE/bug.yml \
    .github/ISSUE_TEMPLATE/ideia.yml .github/ISSUE_TEMPLATE/config.yml \
    .github/workflows/ci.yml .github/workflows/pages.yml site/index.html; do
    [ -s "$arquivo" ] || falhar "falta $arquivo"
done
grep -q 'MIT License' LICENSE || falhar 'LICENSE não é a MIT'
grep -qx '## Vistoria pelo celular' README.md || falhar "README sem a seção 'Vistoria pelo celular'"
grep -qx '## Produção' README.md || falhar "README sem a seção 'Produção'"
grep -qE '^(APP_DEBUG|DEBUGBAR_ENABLED)=true' .env.example && falhar '.env.example liga a depuração'

if grep -hE '^\s*(- )?uses:' .github/workflows/*.yml | grep -vE '@[0-9a-f]{40}( |$)'; then
    falhar 'ação do CI sem SHA fixo'
fi

# A classe [U] impede que este próprio arquivo case com o padrão.
if git grep -nIE '(^|[^A-Za-z0-9_.-])/[U]sers/'; then
    falhar 'caminho de máquina em arquivo versionado'
fi

passo 'links locais da página'
EXIGIR_MIDIA=${EXIGIR_MIDIA:-0} php <<'PHP' || falhar 'link quebrado em site/'
<?php
$broken = 0;
foreach (glob('site/*.html') as $file) {
    $page = new DOMDocument();
    @$page->loadHTML((string) file_get_contents($file));
    $xpath = new DOMXPath($page);
    foreach ($xpath->query('//@src | //@href | //@poster') as $attribute) {
        $link = $attribute->value;
        if (preg_match('~^([a-z]+:|//)~i', $link)) {
            continue;
        }
        [$path, $anchor] = array_pad(explode('#', $link, 2), 2, '');
        if ($path === '') {
            if ($anchor !== '' && $xpath->query(sprintf('//*[@id="%s"]', $anchor))->length === 0) {
                echo "$file: âncora sem destino: #$anchor\n";
                $broken++;
            }
            continue;
        }
        if (file_exists('site/'.$path)) {
            continue;
        }
        if (str_starts_with($path, 'midia/') && getenv('EXIGIR_MIDIA') !== '1') {
            echo "aviso: mídia ainda não gravada: site/$path\n";
            continue;
        }
        echo "$file: não existe: $link\n";
        $broken++;
    }
}
exit($broken === 0 ? 0 : 1);
PHP

passo 'composer setup'
composer setup --no-interaction
passo 'dados de demonstração'
php artisan db:seed --class=DemoSeeder --force
passo 'composer check'
composer check

passo "servidor em $url"
if curl -s -o /dev/null --max-time 2 "$url"; then
    falhar "a porta $porta já está ocupada"
fi
php artisan fleetdue:servir --host=127.0.0.1 --port="$porta" --tries=0 --no-reload >"$tmp/servidor.log" 2>&1 &
servidor=$!

for _ in $(seq 1 100); do
    curl -sf -o /dev/null --max-time 2 "$url/up" && break
    kill -0 "$servidor" 2>/dev/null || break
    sleep 0.1
done
curl -sf -o /dev/null --max-time 5 "$url/up" || { cat "$tmp/servidor.log" >&2; falhar '/up não respondeu'; }
echo '/up respondeu 200'

pagina=$(curl -sf --max-time 10 -c "$tmp/cookies" -b "$tmp/cookies" "$url/login") || falhar 'a tela de login não respondeu'
token=$(sed -n 's/.*name="_token" value="\([^"]*\)".*/\1/p' <<<"$pagina" | head -n 1)
[ -n "$token" ] || falhar 'a tela de login veio sem o formulário'
echo '/login respondeu 200 com o formulário'

# Conta criada pelo DemoSeeder, só no banco descartável deste clone.
final=$(curl -sf -L --max-time 20 -c "$tmp/cookies" -b "$tmp/cookies" -o "$tmp/hoje.html" -w '%{url_effective}' \
    --data-urlencode "_token=$token" --data-urlencode 'email=gerente@example.com' \
    --data-urlencode 'password=demonstracao' "$url/login") || falhar 'o login falhou'
[ "$final" = "$url/hoje" ] || falhar "o login parou em $final, não em /hoje"
grep -q 'timeline' "$tmp/hoje.html" || falhar "a tela 'Hoje' veio sem a linha do tempo"
echo "login com a conta de demonstração chegou em /hoje"

# Por último, para o resto ser conferido mesmo num repositório que ainda não pode ir ao ar.
passo 'histórico do Git'
git log --all -p -m --text >"$tmp/historico"
if linhas=$(LC_ALL=C grep -acE '(^|[^A-Za-z0-9_.-])/[U]sers/' "$tmp/historico"); then
    falhar "caminho de máquina em $linhas linhas do histórico, somando todos os ramos e tags da pasta de origem; não envie o ramo ou a tag que traz esse caminho"
fi

echo 'APROVADO'
