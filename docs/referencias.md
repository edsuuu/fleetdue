# Referências da identidade "Balcão e pátio"

Consultadas em 22/12/2026. Nada de código, imagem ou texto foi copiado; só ideias e medidas.

## 1. Placa Mercosul

<https://pt.wikipedia.org/wiki/Placas_de_identificação_de_veículos_no_Mercosul>

- **Tirado:** faixa azul no topo com "BRASIL", caracteres pretos em fundo branco para carro particular, faixa de 30 mm numa placa de 400 × 130 mm.
- **Inventado:** o componente `x-plate` (Overpass Mono no lugar da fonte FE-Schrift, sem bandeira nem emblema), o azul `#0a3d91` e a faixa no cartão de entrada.

## 2. Carbon Design System, tabela de dados

<https://carbondesignsystem.com/components/data-table/style/>

- **Tirado:** linha de 40 px (tamanho médio), texto da linha em 14 px.
- **Inventado:** cabeçalho em 12 px, blocos com rótulo quando a tabela não cabe.

## 3. GOV.UK Design System, foco e cor

<https://design-system.service.gov.uk/get-started/focus-states/> e <https://design-system.service.gov.uk/styles/colour/>

- **Tirado:** foco precisa ser evidente e sólido, não uma mudança sutil de cor; lá é amarelo `#ffdd00` sobre texto `#0b0c0c`.
- **Inventado:** aqui o foco é contorno de 2 px no azul da placa, afastado 2 px. O amarelo `#f2b705` fica reservado para o que pede atenção.

## Do projeto, sem referência externa

Os valores de cor, fonte, espaço, raio e movimento vêm da tabela de tokens em `arquitetura.md`. A marca foi desenhada aqui para o nome fleetdue: um F em que a haste amarela é a linha de "agora" e as duas barras são locações com hora de voltar. A assinatura é uma placa de estrada, "fleet" no azul e "due" no amarelo.

## Fontes

Overpass e Overpass Mono, a letra das placas de estrada, licença SIL OFL 1.1 (textos em `site/fonts/`). Os arquivos `woff2` do subconjunto latino saíram dos pacotes `@fontsource/overpass@6.0.0` e `@fontsource/overpass-mono@6.0.0` do npm, sem virar dependência do projeto.
