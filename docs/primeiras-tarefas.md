# Primeiras tarefas

Coisas reais que faltam. Antes de começar, abra uma issue para combinar o desenho.

| Tarefa | Por onde começar | Tamanho |
|---|---|---|
| Aplicar a orientação EXIF também em WebP e PNG | `app/Services/InspectionService.php`, `tests/Feature/Inspections` | pequeno |
| Agendar `fleetdue:anonimizar-inativos` pelo agendador do Laravel | `bootstrap/app.php`; hoje o comando é chamado à mão ou pelo cron | pequeno |
| Comando `fleetdue:backup` que copie o banco e as fotos com o sistema no ar | `app/Console/Commands` | pequeno |
| Trocar o papel de um usuário sem desativar a conta | `app/Livewire/Users`, `tests/Feature/Users` | pequeno |
| Linha do tempo que se atualiza sozinha | `app/Livewire/Availability/Timeline.php` | pequeno |
| Alvo de toque de 44 px para barras curtas da linha do tempo no celular | `site/components.css`, `resources/views/components/timeline.blade.php` | médio |
| Conferir as telas com leitor de tela, no Safari de um iPhone e com zoom de 200%, e corrigir o que aparecer | `resources/views` | médio |
| Prorrogar contrato em aberto sem permitir sobreposição | `app/Services/RentalService.php`, `VehicleSchedule` | grande |
| Extras da locação (cadeirinha, condutor adicional, proteções) | `app/Domain/RentalPricing.php` | grande |
| Tarifa por temporada ou fim de semana | `app/Domain/RateSnapshot.php` | grande |
| Registrar recebimentos do valor fechado | tabela nova, ficha da locação | grande |
| Aviso de retirada e devolução por e-mail | notificações do Laravel e uma fila | grande |
