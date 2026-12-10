import { defineDeck } from "@/deck/types"

// The presentation: one entry per slide, drawn by the layouts in src/deck/layouts (ADR 0015).
// This example shows the layouts with fixed numbers; a real deck loads them from the company's data.
export default defineDeck({
  title: "Apresentação de exemplo",
  footer: "Promofarma · Resultado de novembro · Dezembro de 2026",
  slides: [
    {
      layout: "cover",
      eyebrow: "Diretoria Comercial · Dezembro de 2026",
      title: "Resultado de novembro",
      subtitle: "Vendas das lojas contra a meta do mês",
      notes: "Abrir agradecendo a presença. Hoje: números do mês, destaques e próximos passos.",
    },
    {
      layout: "cards",
      title: "Pauta",
      items: [
        { title: "O mês em números", text: "Faturamento, meta, ticket e rupturas.", meta: "10 min" },
        { title: "Vendas por semana", text: "Onde passamos a meta.", meta: "10 min" },
        { title: "Próximos passos", text: "O que muda em dezembro.", meta: "10 min" },
      ],
    },
    {
      layout: "numbers",
      title: "O mês em números",
      kpis: [
        { label: "Faturamento", value: 48_200_000, format: "currency", delta: 0.082, deltaLabel: "vs. outubro" },
        { label: "Meta atingida", value: 1.034, format: "percent" },
        { label: "Ticket médio", value: 87.4, format: "currency", delta: 0.021, deltaLabel: "vs. outubro" },
        { label: "Rupturas", value: 0.046, format: "percent", delta: -0.12, deltaLabel: "vs. outubro", higherIsBetter: false },
      ],
      highlight: "Meta batida pelo terceiro mês seguido",
      notes: "Meta batida pelo terceiro mês seguido. Ruptura caiu 12%.",
    },
    {
      layout: "chart",
      title: "Vendas por semana",
      chart: "bar",
      x: "semana",
      series: [
        { key: "vendas", label: "Vendas" },
        { key: "meta", label: "Meta" },
      ],
      format: "currency",
      data: [
        { semana: "Semana 1", vendas: 11_100_000, meta: 11_500_000 },
        { semana: "Semana 2", vendas: 12_300_000, meta: 11_500_000 },
        { semana: "Semana 3", vendas: 11_900_000, meta: 11_500_000 },
        { semana: "Semana 4", vendas: 12_900_000, meta: 12_100_000 },
      ],
      caption: "Fonte: vendas das lojas, valores brutos.",
    },
    {
      layout: "table",
      tone: "escuro",
      title: "Lojas com maior crescimento",
      columns: [
        { key: "loja", label: "Loja" },
        { key: "cidade", label: "Cidade" },
        { key: "vendas", label: "Vendas", format: "currency" },
        { key: "crescimento", label: "Crescimento", format: "percent" },
      ],
      data: [
        { loja: "Loja 12", cidade: "Belém", vendas: 1_820_000, crescimento: 0.184 },
        { loja: "Loja 31", cidade: "Ananindeua", vendas: 1_240_000, crescimento: 0.152 },
        { loja: "Loja 7", cidade: "Castanhal", vendas: 980_000, crescimento: 0.131 },
        { loja: "Loja 22", cidade: "Marabá", vendas: 1_110_000, crescimento: 0.117 },
      ],
    },
    {
      layout: "steps",
      title: "Margem: o caminho até a meta",
      steps: [
        { value: "37,2%", label: "Margem hoje", text: "novembro de 2026" },
        { value: "+1,5 p.p.", label: "Mix de canais", text: "frete e taxas por canal" },
        { value: "39,7%", label: "Meta", text: "dezembro de 2026" },
      ],
    },
    {
      layout: "comparison",
      title: "Ruptura de estoque",
      before: { heading: "Outubro", value: "5,2%", bullets: ["Reposição semanal", "Pedido manual"] },
      after: { heading: "Novembro", value: "4,6%", bullets: ["Reposição duas vezes por semana", "Pedido sugerido pelo sistema"] },
    },
    {
      layout: "bullets",
      title: "Próximos passos",
      bullets: ["Levar a reposição sugerida para todas as lojas", "Revisar a meta de dezembro por região", "Acompanhar a ruptura semanalmente"],
    },
    {
      layout: "closing",
      eyebrow: "Próxima reunião em janeiro",
      title: "Obrigado",
      subtitle: "Perguntas?",
    },
  ],
})
