# Segurança

## Como avisar

Não abra issue pública. Use o relato privado do GitHub: aba **Security**, **Report a vulnerability**.

Diga o que dá para fazer, os passos para repetir e a versão (commit). Não envie dado pessoal real: reproduza com os dados de demonstração.

## Versões

Só a `main` recebe correção.

## O que conta

Acesso sem login, atendente fazendo ação de gerente, CPF ou CNH em log, URL ou trilha de auditoria, foto de vistoria aberta sem login, duas ocupações gravadas para o mesmo carro no mesmo período.

## O que já se sabe

- As contas do `DemoSeeder` têm senha conhecida. Ele se recusa a rodar com `APP_ENV=production`.
- O servidor de `fleetdue:servir` não tem HTTPS. Fora de rede de confiança, siga a seção Produção do README.
- Cópias de segurança antigas continuam com os dados de um cliente anonimizado depois.
