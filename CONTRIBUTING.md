# Como contribuir

Obrigado por olhar o projeto. Uma lista de tarefas para começar está em [`docs/primeiras-tarefas.md`](docs/primeiras-tarefas.md).

## Antes de escrever

Abra uma issue dizendo o problema e o que pretende mudar. Vale sobretudo para o que mexe na agenda, no preço ou em dado pessoal.

## Ambiente

Siga o [README](README.md#usar). Para desenvolver:

```bash
composer check          # análise estática, estilo e testes
composer lint           # arruma o estilo
npm run build           # CSS e JS
```

## Regras do código

- Código e identificadores em inglês; rotas, telas e documentação em português.
- `app/Domain` é PHP puro. Regra de negócio fica em `app/Services`; a tela valida a entrada e chama um serviço.
- Toda escrita na agenda passa por `VehicleSchedule::write`.
- Dinheiro é `int` em centavos.
- Cor só por token de `site/tokens.css`, e peça nova entra em `site/design-system.html`. Não há barra lateral: a navegação é a faixa de contadores e o menu "Cadastros". Tela nova se opera por teclado, tem foco visível e trata vazio, carregando, erro e sucesso.
- Mudança de comportamento vem com teste.
- Dependência nova precisa de motivo na issue.
- Nada de dado pessoal real, segredo ou caminho da sua máquina em arquivo, print ou mensagem de commit.

O desenho do sistema está em [`docs/arquitetura.md`](docs/arquitetura.md) e os motivos em [`docs/decisoes.md`](docs/decisoes.md).

## Commits e pull request

Commits pequenos, de uma linha (`feat: ...`, `fix: ...`). No pull request, diga o que mudou e o comando que você rodou para conferir. Contribuições saem sob a licença MIT.
