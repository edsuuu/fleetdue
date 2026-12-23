#!/usr/bin/env bash
# Cria, numa pasta nova, o repositório que pode ir ao ar: a árvore do HEAD num commit só.
# O histórico de desenvolvimento cita caminho de máquina e fica fora. Não faz push nem mexe neste repositório.
#   uso: bash bin/preparar-publicacao.sh <pasta que ainda não existe>
set -euo pipefail

raiz=$(cd "$(dirname "$0")/.." && pwd)
destino=${1:?uso: bash bin/preparar-publicacao.sh <pasta que ainda não existe>}

falhar() {
    echo "REPROVADO: $*" >&2
    exit 1
}

[ ! -e "$destino" ] || falhar "$destino já existe"
[ -z "$(git -C "$raiz" status --porcelain)" ] || falhar 'há mudanças sem commit; elas ficariam de fora'

email=$(git -C "$raiz" var GIT_AUTHOR_IDENT)
[[ "$email" == *@users.noreply.github.com\>* ]] || falhar 'o e-mail do autor não é o noreply do GitHub'

# -a confere também imagem, vídeo e PDF. O git grep sai com 1 quando não acha nada e com mais quando dá erro.
situacao=0
git -C "$raiz" grep -a -n -E -e '(^|[^A-Za-z0-9_.-])/[U]sers/' -e "$(id -un)" HEAD || situacao=$?
[ "$situacao" -eq 1 ] || falhar 'caminho ou usuário da máquina na árvore atual'

commit=$(git -C "$raiz" commit-tree 'HEAD^{tree}' -m 'feat: locadora, da reserva à devolução')
git init --quiet --initial-branch=main "$destino"
git -C "$destino" fetch --quiet "$raiz" "$commit"
git -C "$destino" reset --quiet --hard FETCH_HEAD

echo "Pronto em $destino, com $(git -C "$destino" rev-list --all --count) commit."
echo "Antes do push, rode lá: EXIGIR_MIDIA=1 bash bin/conferir-repo.sh"
