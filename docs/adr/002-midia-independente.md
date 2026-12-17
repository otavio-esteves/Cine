# ADR-002 · Armazenamento e distribuição independentes da aplicação

**Estado** · arquitetura adotada. Escolha do fornecedor pendente. **Responsável** · Engenharia e direitos.

O catálogo e a autorização ficam no PostgreSQL e no Laravel. Upload direto, transcodificação e HLS usam armazenamento e distribuição dedicados. Originais aprovados e metadados exportáveis ficam sob controle do titular. Cada derivado se relaciona a uma versão imutável.

A entrega de MP4 pelo Nginx do protótipo simplifica a demonstração local. O MVP precisa de qualidade adaptativa, segregação de originais, autorização e retirada por versão. Considerar um VOD gerenciado e uma composição S3, MediaConvert e CloudFront. A composição envolve controlar eventos, distribuição e reconciliação em serviços distintos.

A operação deve preservar originais de forma independente, medir a retirada de novas entregas e confirmar que o custo cabe no orçamento. Revisar após a prova de conceito com mídia autorizada. [Avaliação inicial de VOD](../vod-m0.md)
