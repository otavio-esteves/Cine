# cinne

Catálogo editorial de filmes e séries fictícios, com cinco curtas do Blender Studio disponíveis para assistir. A busca, as coleções, a lista e a retomada da reprodução funcionam no navegador. A lista, o progresso e a preferência de legenda são salvos no dispositivo.

## Executar

Na raiz do projeto, inicie um servidor local e abra `http://127.0.0.1:8000`.

```sh
python3 -m http.server 8000 --bind 127.0.0.1
```

O site usa HTML, CSS e JavaScript, sem etapa de compilação. Na hospedagem, sirva a raiz do projeto e habilite requisições parciais (`Range`) para que as buscas de posição no vídeo funcionem durante o carregamento.

## Player

Os controles somem após três segundos de inatividade durante a reprodução. Mova o ponteiro, toque no vídeo ou use o teclado para exibi-los. Em uma tela de toque, o botão da barra pausa ou retoma o vídeo. Use **Legendas em português** ou pressione `C` para alternar as legendas descritivas.

## Testes

Com Node.js 20 ou superior, instale as dependências de teste e o Chromium.

```sh
npm ci
npx playwright install chromium
npm test
```

`npm run test:catalog` roda as verificações de créditos, arquivos, IDs e legendas sem abrir o navegador. Para usar um Chrome já instalado, informe o executável na variável `CINNE_BROWSER` ao rodar os testes de navegador.

## Fontes e licenças

O botão **Fontes e licenças** no rodapé lista os créditos dos curtas e das fotos. O catálogo está em [assets/catalog.js](assets/catalog.js). A autoria e a fonte destas sete artes já presentes no primeiro commit seguem pendentes de verificação e estão registradas como tal no catálogo: O Último Farol, Cidade de Neon, Além do Inverno, Lado B, Órbita Zero, Maré Selvagem e Estrada de Poeira.

As [faixas WebVTT em português](assets/legendas) descrevem sons, vocalizações e mudanças de trilha nos MP4 locais. As faixas de Spring e Charge adaptam as legendas inglesas do Wikimedia Commons de Gerald Waldo Luis (Spring) e de FunLater e Anthony2106 (Charge). [Spring](https://commons.wikimedia.org/wiki/TimedText:Spring_-_Blender_Open_Movie.webm.en.srt), [Charge](https://commons.wikimedia.org/wiki/TimedText:Charge_-_Blender_Open_Movie-full_movie.webm.en.srt) e [licença CC BY-SA 4.0 das adaptações](https://creativecommons.org/licenses/by-sa/4.0/).
