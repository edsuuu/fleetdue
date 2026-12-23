# locadora: objetivo

Nome provisório. Licença MIT.

## Para quem

Locadora de veículos pequena, com uma unidade e frota de até umas 200 unidades, que hoje controla reservas em planilha ou caderno. Quem usa:

- **Atendente**: reserva, entrega o carro, recebe de volta.
- **Gerente**: tudo do atendente, mais tarifas, usuários, dados pessoais e histórico.

A locadora instala no próprio servidor ou computador. Não há serviço externo obrigatório.

## O que a pessoa consegue

Do telefonema do cliente até o carro de volta no pátio, sem planilha:

1. Ver quais carros estão livres num período e quanto custa.
2. Reservar sem risco de dois clientes no mesmo carro.
3. Entregar o carro com vistoria fotográfica e contrato impresso.
4. Receber o carro, vistoriar de novo e saber na hora o que o cliente deve: diárias, horas extras, quilômetros, combustível e avarias.
5. Ligar uma multa de trânsito que chega semanas depois ao contrato e ao cliente certos.
6. Tirar um carro de circulação para manutenção e ser avisada da revisão.
7. Guardar CPF e CNH do cliente do jeito que a LGPD pede.

## Critérios de aceite

Cada um se confere com sim ou não. O teste citado nasce na tarefa indicada em `docs/plano.md`; o resultado vai para `docs/validacao.md`.

### Instalação

1. Em máquina com PHP 8.4, Composer 2 e Node 22 ou mais novo, quem segue o `README.md` a partir de um clone limpo chega à tela "Hoje" com dados de demonstração, usando só `composer setup`, `php artisan db:seed --class=DemoSeeder` e `php artisan locadora:servir`. Esse comando sobe o servidor com os limites de envio que a vistoria precisa; o `php artisan serve` puro não serve, porque o PHP padrão aceita arquivo de 2 MB. Banco é um arquivo SQLite; nenhum outro serviço é instalado. O README também explica como abrir a vistoria no celular pela rede local e como configurar produção (depuração desligada, HTTPS por proxy, limites do PHP-FPM). Prova: `tests/Feature/Setup/ServeLimitsTest.php` (T1) e `bash bin/conferir-repo.sh` (T8).

### Agenda do veículo

2. Não existe caminho que grave duas locações não canceladas com períodos sobrepostos no mesmo veículo: nem pela tela, nem por duas abas, nem por 8 processos disputando ao mesmo tempo, nem editando período, trocando o veículo ou reativando uma locação cancelada, nem por `INSERT` direto no banco. Prova: `tests/Feature/Scheduling` (T1), que inclui 8 processos com exatamente 1 vencedor e carga aleatória terminando com 0 sobreposições.
3. O período é semiaberto: uma locação pode começar no mesmo minuto em que a anterior termina. Prova: `tests/Feature/Scheduling/NoOverlapTest.php` (T1).
4. Manutenção ocupa a agenda como uma locação: veículo em manutenção não aparece como livre nem aceita reserva no período, e manutenção não entra em cima de locação. Prova: `tests/Feature/Scheduling` (T1) e `tests/Feature/Maintenance` (T3).
5. Um veículo tem no máximo uma locação em aberto (carro na rua). Retirar um carro que ainda não voltou é recusado. Prova: `tests/Feature/Pickup` (T6).

### Disponibilidade e reserva

6. Dado um período e, se quiser, uma categoria, a tela lista exatamente os veículos ativos livres no período inteiro, com o valor estimado. Carro que ainda não voltou (locação em aberto com fim previsto vencido) ou que continua na oficina (manutenção vencida sem conclusão) não é listado e não aceita reserva, mudança de período, troca nem retirada, qualquer que seja o período pedido, até a devolução ou a conclusão. Prova: `tests/Feature/Scheduling/OverdueTest.php` (T1) e `tests/Feature/Availability` (T5).
7. A linha do tempo mostra, por veículo, reservas, locações em aberto, atrasos e manutenções dos próximos 14 dias, e bate com o banco. Prova: `tests/Feature/Availability/TimelineTest.php` (T5).
8. Uma reserva pode ser criada, ter o período alterado, trocar de veículo e ser cancelada. Cancelar libera o período na hora. Prova: `tests/Feature/Scheduling/RentalServiceTest.php` (T1) e `tests/Feature/Rentals` (T5).

### Dinheiro

9. Todo valor é inteiro em centavos, do formulário ao banco. Não há `float` no caminho do dinheiro. "1.234,56" vira `123456` e volta como "R$ 1.234,56". Prova: `tests/Unit/Domain/MoneyTest.php` e teste de arquitetura que proíbe `float` em `app/Domain` (T1).
10. O valor estimado segue a mesma regra do fechamento (seção Preço de `docs/arquitetura.md`): diárias pela faixa da categoria (faixas por quantidade de dias), mais horas extras quando o período passa de dias cheios além da tolerância. Prova: `tests/Unit/Domain/RentalPricingTest.php` (T1).
11. Mudar a tarifa não muda o valor de locação já criada. Prova: `tests/Feature/Fleet/RateSnapshotTest.php` (T3).

### Retirada, vistoria e contrato

12. A retirada só conclui com CNH preenchida e válida até o fim do período, com fim previsto ainda no futuro (reserva retirada depois do fim pede novo fim na própria tela), e com vistoria de retirada contendo quilometragem, nível de combustível (0 a 8 oitavos), checklist e ao menos 4 fotos (mínimo configurável). Prova: `tests/Feature/Pickup` (T6).
13. Foto aceita JPEG, PNG ou WebP de até 8 MB. O arquivo guardado é regravado sem EXIF (some a localização do GPS), na orientação correta, com lado maior de até 1600 px, fora da pasta pública. Só usuário autenticado abre. Cada foto sobe numa requisição própria. No servidor iniciado como manda o README, foto de 8 MB passa; se o limite do PHP for menor que o da aplicação, a tela avisa antes do envio e mostra erro claro quando o envio falha. Prova: `tests/Feature/Inspections` (T6), `tests/Feature/Setup/ServeLimitsTest.php` (T1) e roteiro E2E com 4 fotos em tamanho de celular, uma perto de 8 MB (T9).
14. O contrato abre em página própria e imprime em A4 com locadora, cliente, veículo, período, valores, vistoria de retirada e cláusula de privacidade. Prova: `tests/Feature/Contract` (T6) e PDF gerado no roteiro E2E (T9).

### Devolução

15. A devolução exige vistoria de devolução com quilometragem maior ou igual à da retirada e ao menos um minuto depois da retirada. O fechamento lança linhas de diárias usadas, horas extras, quilômetros excedentes, combustível faltante e avarias informadas; o total é a soma das linhas. Os casos da tabela de `docs/arquitetura.md` (seção Preço) dão exatamente os valores listados. Prova: `tests/Unit/Domain/RentalPricingTest.php` (T1) e `tests/Feature/Return` (T7).
16. Ao fechar, o período da locação termina no momento da devolução e o veículo volta a aparecer como livre a partir dali. A quilometragem do veículo é atualizada. O fim combinado na retirada continua gravado: o contrato reaberto depois da devolução mostra o mesmo período que foi impresso, e a mudança de estado fica na trilha de auditoria com os valores de antes e de depois. Prova: `tests/Feature/Return` (T7).
17. Locação em aberto depois do fim previsto aparece como atrasada. Se a devolução atrasada alcança a reserva ou a manutenção seguinte do mesmo veículo, a tela lista cada ocupação atingida e só fecha depois de resolver todas: reserva troca de veículo ou é cancelada; manutenção é adiada para a devolução ou cancelada. Em nenhum momento fica gravada uma sobreposição. Prova: `tests/Feature/Return/LateReturnTest.php` (T7).

### Multas e manutenção

18. Ao lançar uma multa de trânsito com placa e data e hora da infração, o sistema aponta a locação e o cliente que estavam com o carro, ou "sem locação no momento". Infração ocorrida depois do fim previsto, com o carro ainda na rua, é ligada à locação em aberto. A multa passa por pendente, repassada e quitada, e pode levar taxa administrativa. Prova: `tests/Feature/Fines` (T3).
19. Manutenção é agendada com período, remarcada, concluída com custo e quilometragem, e pode ser cancelada. Concluir manutenção que ainda não começou é recusado com a orientação de cancelar. Veículo com quilometragem igual ou acima da próxima revisão aparece no alerta. Prova: `tests/Feature/Maintenance` (T3).

### Painel

20. A tela "Hoje" lista retiradas do dia, devoluções do dia, atrasadas, reservas não retiradas, veículos em manutenção, revisões vencidas e multas pendentes, com contagens iguais às do banco. Prova: `tests/Feature/Today` (T5).

### Dados pessoais (LGPD)

21. CPF e número da CNH ficam cifrados no banco: o valor bruto da coluna não contém os dígitos. A busca por CPF exato funciona e CPF repetido é recusado. Prova: `tests/Feature/Privacy/EncryptionTest.php` (T4).
22. Listagens mostram CPF mascarado (`***.456.789-**`). Abrir o dado completo (ficha, contrato) grava quem viu, quando e de qual cliente no canal `lgpd`. CPF e CNH não aparecem em log, trilha de auditoria nem URL. Prova: `tests/Feature/Privacy/ExposureTest.php` (T4), com a auditoria ligada no teste.
23. O gerente exporta os dados de um cliente em JSON e anonimiza cliente sem reserva, sem locação em aberto e sem multa pendente; a recusa diz o motivo. Os contratos antigos continuam, sem identificação. Depois de anonimizar, nome, CPF, CNH, nascimento, telefone e e-mail do cliente não existem mais em `customers` nem em `audits`. O comando `locadora:anonimizar-inativos` faz o mesmo, com a mesma verificação, para clientes sem locação há N anos (padrão 5) e apaga as fotos dessas locações. Prova: `tests/Feature/Privacy/DataSubjectTest.php` (T4, com a auditoria ligada no teste; T6 completa as fotos).

### Acesso

24. Visitante só vê o login. Não há cadastro público. Atendente não abre tarifas, usuários, exportação, anonimização nem visualizador de logs, nem pela tela nem chamando a ação direto. Prova: `tests/Feature/Rates/AccessTest.php` (T3, tarifas) e `tests/Feature/Users/AccessTest.php` (T4, o restante).

### Tela

25. Tudo se opera por teclado, com foco visível. Os pares de cor dos tokens passam em AA (4,5:1 texto, 3:1 borda de campo e foco). `prefers-reduced-motion` desliga animação. As telas do roteiro não têm violação `serious` ou `critical` no axe. Retirada e devolução funcionam em 375 px de largura. Prova: `tests/Unit/DesignTokensTest.php` (T2) e roteiro E2E (T9).
26. Em uso, o navegador não faz requisição a nenhum endereço fora do próprio servidor (fontes e scripts locais). Prova: roteiro E2E (T9).

### Repositório e página

27. O repositório tem `LICENSE` (MIT), `CONTRIBUTING.md`, `CODE_OF_CONDUCT.md`, `SECURITY.md`, modelos de issue e de PR, CI, `README.md`, `README.en.md` e `docs/primeiras-tarefas.md`. Os comandos do CI passam localmente. Prova: `bash bin/conferir-repo.sh` (T8).
28. `site/index.html` abre sem build, com prints e vídeo gravados do produto rodando, e sem link quebrado. Prova: `bash bin/conferir-repo.sh` (T8) e mídia de T9.

## Fora da v1

- Reserva feita pelo próprio cliente (portal público) e qualquer tela para o cliente.
- Pagamento online, caução, pré-autorização e controle de recebimentos. O fechamento mostra o total devido; o recebimento acontece fora do sistema.
- Mais de uma unidade, devolução em outra unidade, mais de uma empresa na mesma instalação.
- Assinatura eletrônica. O contrato é impresso e assinado em papel.
- Consulta automática de multas ou de CNH em órgão de trânsito. Foto ou leitura automática da CNH.
- Extras (cadeirinha, condutor adicional, proteções), tarifa por temporada ou fim de semana, cupom.
- Prorrogação de contrato em aberto. Carro que passa do fim previsto fica como atrasado e fora da busca até a devolução; a cobrança é pelo tempo usado.
- Avisos por e-mail, SMS ou WhatsApp. Rastreamento do veículo.
- Relatórios financeiros e exportação contábil.
- PostgreSQL e MySQL. A v1 roda em SQLite.
- Aplicativo nativo. A vistoria usa o navegador do celular.
- Tradução da interface. A v1 é em português do Brasil.

## Franqueza

- O texto do contrato e a cláusula de privacidade são modelo. Não são parecer jurídico; a locadora revisa com advogado antes de usar.
- O sistema ajuda a cumprir a LGPD (minimização, cifra, registro de acesso, exportação, anonimização, retenção). Não substitui o encarregado nem as políticas internas da locadora.
- Fotos HEIC do iPhone não são aceitas; o navegador costuma converter para JPEG ao enviar. Não foi testado em aparelho físico.
- O servidor embutido do PHP (`locadora:servir`) atende uma requisição por vez e serve para experimentar e para locadora pequena. Produção com vários atendentes pede PHP-FPM ou equivalente, descrito no README e não testado nesta máquina.
