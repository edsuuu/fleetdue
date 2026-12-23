{{-- Modelo, sem revisão jurídica: a locadora revisa com advogado antes de usar. --}}
<section class="contract-clauses">
    <h2>Condições</h2>
    <ol>
        <li>O locatário recebe o veículo no estado descrito na vistoria de retirada e o devolve até a data combinada, no mesmo estado, salvo o desgaste do uso normal.</li>
        <li>A cobrança final considera o tempo de uso. Passadas diárias completas, há tolerância de {{ $toleranceMinutes }} minutos; depois dela, cada hora iniciada custa 1/{{ $extraHourDivisor }} da diária, até o limite de uma diária.</li>
        <li>Quilometragem excedente, combustível faltante e avarias apurados na devolução são cobrados pelos valores deste contrato. O valor previsto não inclui essas cobranças.</li>
        <li>Somente o condutor identificado neste contrato pode dirigir o veículo, com a CNH válida.</li>
        <li>Multas de trânsito cometidas durante a locação são do locatário, que autoriza a indicação dele como condutor infrator.</li>
        <li>Acidente, furto, roubo ou defeito devem ser avisados à locadora imediatamente.</li>
    </ol>
</section>

<section>
    <h2>Privacidade</h2>
    <p>
        A locadora trata nome, CPF, dados da CNH, nascimento, telefone e e-mail do locatário para executar este contrato e cumprir obrigações legais,
        como a indicação de condutor em multa. O titular pode pedir acesso, correção, cópia e, quando a lei permitir, a eliminação dos dados.
        Contato sobre privacidade: {{ $privacyContact === '' ? 'no balcão da locadora' : $privacyContact }}.
    </p>
</section>
