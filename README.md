# HTML Templates Lite

> Crie templates HTML/CSS reusáveis e aplique em qualquer post, página ou custom post type, ignorando o tema ativo só nessas URLs. Sem page builder.

![WordPress](https://img.shields.io/badge/WordPress-6.4%2B-21759B?style=flat-square&logo=wordpress)
![PHP](https://img.shields.io/badge/PHP-7.4%2B-777BB4?style=flat-square&logo=php&logoColor=white)
![Versão](https://img.shields.io/badge/vers%C3%A3o-0.8.0-blue?style=flat-square)
![Licença](https://img.shields.io/badge/licen%C3%A7a-GPL--2.0%2B-green?style=flat-square)

## O que é

A maioria dos construtores visuais (Elementor, Divi, Bricks, Oxygen) resolve "fugir do tema" trazendo de volta um editor visual inteiro. Este plugin faz só a parte de infraestrutura — desligar o tema para uma URL específica e servir HTML/CSS puro — reaproveitando o que o WordPress já traz pronto: `wp_head`, `wp_body_open`, `wp_footer`, o sistema de revisões e o editor de código nativo (CodeMirror). É para quem sabe escrever HTML e CSS e quer controle total do markup, sem carregar uma biblioteca de widgets.

O resto do site continua normal, com o tema de sempre. Se o template escolhido manualmente ficar indisponível, o plugin verifica as regras de exibição. Sem uma regra aplicável com template publicado, a página volta ao tema.

## Recursos

- **Template reusável** — o HTML/CSS mora num custom post type "Template HTML"; cada post/página só guarda uma referência. Editar o template atualiza todas as páginas que o usam.
- **`{{include:slug}}`** — inclui um template dentro de outro (ex.: header e footer reusáveis), com proteção contra loops de inclusão.
- **`{{loop}}`** — lista posts reais do WordPress dentro do template, com filtro por categoria/tag/autor/busca. Em templates de arquivo, o loop auto-detecta o contexto da URL: o mesmo template de categoria serve para todas as categorias.
- **Paginação nativa** — com `paged="true"` no `{{loop}}` e a tag `{{pagination}}`, a navegação entre páginas funciona (na `/page/2/` o loop lista os próximos posts em vez de repetir os primeiros).
- **Assets por template** — `{{assets_url}}` aponta pra pasta do template em `uploads/htl-templates/{slug}/` (criada no salvamento): envie os arquivos do template pronto por FTP e referencie com caminhos relativos.
- **Menus nativos** — `{{menu location="primary"}}` imprime o menu do WordPress na marcação do template.
- **Regras de exibição** — aplique um template a todos os posts de um tipo (ou de uma categoria) na tela de Ajustes; a metabox de cada post vence quando tem escolha manual.
- **Shortcodes processados** — plugins de formulário (Contact Form 7, Gravity Forms) entram colando o shortcode no template.
- **Home e arquivos** — tela de Ajustes para escolher template de home, categoria, tag, autor, data, busca e 404.
- **Prévia ao vivo**, **Abrir versão salva** e **Salvar como cópia** na tela de edição.
- **Editor de código** com destaque de sintaxe (CodeMirror nativo do core). Tags clicáveis inserem no HTML, na posição do cursor; `{{include}}` e `{{menu}}` têm seletor; o formulário **Inserir lista de posts** monta o bloco `{{loop}}`.
- **Revisões nativas** — compare e restaure o HTML e o CSS no editor do template (WP 6.4+).
- **Posts com senha continuam protegidos** — inclusive dentro de `{{loop}}`.
- **Extensível sem editar o plugin** — cinco filtros para desenvolvedores.

## Instalação

1. Envie a pasta `html-templates-lite` para `/wp-content/plugins/`, ou instale o .zip em Plugins → Adicionar novo → Enviar plugin.
2. Ative o plugin.
3. Vá em **Templates HTML → Adicionar novo**, dê um nome (o slug vira o identificador usado em `{{include:slug}}`) e escreva o HTML e o CSS. Na mesma tela, **Tags do template** insere placeholders no cursor; **Inserir lista de posts** monta um `{{loop}}`.
4. Edite qualquer post ou página, escolha o template no seletor "Template HTML/CSS" e publique.

## Uso

### Começar com um modelo

Em **Templates HTML → Adicionar novo**, abra **Modelos iniciais**, selecione uma miniatura e clique em **Usar modelo**. A biblioteca abre automaticamente quando o HTML e o CSS estão vazios. O modelo preenche o editor sem salvar nem publicar. Se já houver código, o editor pede confirmação antes de substituí-lo. O título que você digitou é preservado.

| Modelo | Como usar |
|---|---|
| Página em branco | Comece do zero ou limpe os dois campos de código. |
| Artigo de blog e landing page | Selecione um conteúdo real na prévia e vincule o template ao post ou página desejada. |
| Lista de posts, resultados de busca e página 404 | Confira o layout em **Arquivo genérico**. Depois de publicar o template, selecione-o em **Ajustes** para a condição desejada. |
| Cabeçalho e rodapé | Publique cada parte separadamente e insira `{{include:slug}}` no template principal usando o slug publicado. |

### Gerenciar templates

Em **Templates HTML → Todos os templates**, abra os grupos da coluna **Usado por** para ver os links de edição. O painel de publicação do editor também mostra essas referências.

- **Vínculos diretos** lista os conteúdos com escolha manual. Inclui rascunhos, pendentes, agendados e privados quando você tem acesso.
- **Incluído por** mostra os templates que usam diretamente `{{include:slug}}`. Cada origem aparece uma vez, mesmo que repita a inclusão.
- **Home e arquivos** e **Regras de exibição** mostram as configurações vinculadas. Cada regra vale uma referência, independentemente de quantos posts ela alcance.

A lista mostra referências salvas, inclusive as de templates sem publicação. Com JavaScript ativo, o painel pede confirmação antes de mover templates referenciados para a lixeira, inclusive em lote. A confirmação não bloqueia a exclusão por outros meios.

Use **Categorias de templates** para organizar cabeçalhos, rodapés e páginas sem misturá-los às categorias dos posts. Clique em uma categoria na listagem para filtrar. **Salvar como cópia** cria um rascunho com o HTML, o CSS e as categorias originais. Os vínculos continuam apontando para o original.

### Diagnóstico de templates

Abra **Templates HTML → Diagnóstico** para conferir os vínculos salvos que sua conta pode acessar. O painel consulta os dados a cada abertura. Depois de corrigir o conteúdo e salvar, recarregue o diagnóstico.

- **Inclusões quebradas** mostra cada slug ausente ou sem publicação uma vez por template de origem. Confira o slug em `{{include:slug}}` e a publicação da parte incluída.
- **Dependências circulares** mostra caminhos como `pagina → cabecalho → pagina`. Remova uma das inclusões do ciclo. Vários templates podem compartilhar uma parte sem criar um ciclo.
- **Vínculos com templates indisponíveis** identifica posts, páginas, regras e condições de arquivo que apontam para um template ausente ou sem publicação. Use o link da origem para rever a escolha.
- **Nenhuma referência encontrada** lista templates sem vínculos diretos, regras, arquivos ou inclusões por outro template. Verifique usos externos e conteúdos sem acesso antes de decidir se pode excluir algo.

A análise inclui rascunhos, pendentes, agendados, privados e publicados. A lixeira fica fora da lista de origens. O painel não modifica o conteúdo.

### Recuperação local

Após uma pausa de 600 ms na edição, o navegador guarda o título, o HTML e o CSS atuais em `localStorage`. O editor também tenta gravar alterações pendentes quando a aba fica oculta ou a página é fechada. Isso funciona sem conexão depois que o editor foi carregado. Uma interrupção abrupta pode perder as últimas teclas.

Reabra o mesmo template no mesmo navegador, site e conta. Se ainda não tinha salvado o template pela primeira vez, abra **Adicionar novo**. Há uma única cópia local para novos templates por site e conta.

- **Recuperar cópia local** pede confirmação, fecha a prévia ao vivo e preenche os campos do editor. Revise o código e salve no WordPress.
- **Descartar cópia local** apaga a cópia após confirmação e preserva o conteúdo atual do editor. Novas edições voltam a gerar cópias.
- Enquanto uma cópia aguarda decisão, a gravação local fica pausada. Isso também acontece quando o editor detecta uma cópia diferente gravada por outra aba. Resolva o aviso antes de continuar a editar.

O editor remove a cópia quando, ao reabrir, o conteúdo salvo coincide com ela. Uma cópia com mais de sete dias é descartada na próxima leitura. O conteúdo fica em texto simples no perfil do navegador e pode ser lido por scripts da mesma origem. Em um computador compartilhado, salve e descarte as cópias antes de sair. Se o armazenamento estiver bloqueado, cheio ou for limpo, use o JSON exportado ou uma versão salva no WordPress.

### Histórico de revisões

No editor, abra **Histórico de revisões** e escolha uma versão por número, data e hora. A comparação leva em conta as alterações ainda não salvas. O sinal `-` indica as linhas que sairão do editor e `+` indica as que entrarão. Os números em `@@ -3 +5 @@` indicam onde o trecho começa no editor e na revisão.

Clique em **Restaurar no editor** e confirme para substituir o HTML e o CSS. A prévia ao vivo fecha e o título permanece intacto. Revise o resultado antes de salvar ou atualizar o template.

O painel consulta os 20 registros mais recentes do WordPress e exibe apenas revisões com ambos os campos de código, sem salvamentos automáticos. Ele aparece quando há pelo menos uma versão compatível e requer WordPress 6.4 ou superior com revisões habilitadas.

### Importar e exportar JSON

Em **Templates HTML → Todos os templates**, clique em **Exportar JSON** na linha do template para baixar a última versão salva. A ação está disponível para quem pode editar o template.

Para incluir mudanças em andamento, abra **Importar e exportar JSON** no editor. **Exportar JSON** baixa o título, o HTML e o CSS atuais, inclusive alterações não salvas. O arquivo não inclui categorias, regras, imagens ou outros templates. Transfira esses recursos separadamente e confira os slugs das inclusões.

Para importar sem substituir um template, abra **Adicionar novo** e escolha um JSON confiável. A leitura ocorre no navegador e fecha a prévia ao vivo. Se escolher outro arquivo durante a leitura, só a última escolha será considerada. Revise o código e os shortcodes antes de reabrir a prévia ou salvar. A importação não publica o template.

### Transferir vários templates com dependências

1. Em **Templates HTML → Todos os templates**, selecione as linhas, escolha **Exportar JSON com dependências** nas ações em massa e clique em **Aplicar**.
2. No destino, abra **Importar pacote de templates** no topo da lista, escolha o arquivo `htl-bundle.json` de uma fonte confiável e clique em **Importar como rascunhos**.
3. Revise o código e publique primeiro as partes incluídas. Confira os vínculos e as regras do site de destino.

O pacote inclui título, slug, HTML e CSS salvos. O plugin segue as tags `{{include:slug}}` e inclui cada dependência publicada uma vez. Se faltar uma parte ou ela estiver sem publicação, corrija a inclusão antes de exportar. O limite por pacote é de 100 templates, incluindo dependências, e 2 MiB. O servidor pode limitar o envio a um tamanho menor.

A importação cria rascunhos novos a cada envio. Se um slug estiver ocupado, o plugin escolhe outro e atualiza as inclusões do pacote. Os arquivos de mídia, as pastas de assets, as categorias, as regras e os vínculos com posts precisam ser transferidos separadamente. Para um JSON individual, use o importador do editor.

### Editor do template

Use as abas **HTML** e **CSS** para alternar entre os códigos. **Tela cheia** amplia o editor e mantém as ferramentas de inserção disponíveis. O aviso **Alterações não salvas** acompanha os dois campos e desaparece ao desfazer as alterações.

| Atalho | Ação |
|---|---|
| `Ctrl + F` ou `⌘ + F` | Abre **Buscar e substituir** no campo de código e usa o texto selecionado em uma linha como busca. |
| `Enter` ou `Shift + Enter` | No campo de busca, avança ou volta uma ocorrência. No campo de substituição, `Enter` substitui a ocorrência atual. |
| `Ctrl + S` ou `⌘ + S` | Salva pelo WordPress com o foco no editor. Rascunhos continuam como rascunhos. |
| `{{` | Mostra até cinco sugestões de tags no HTML. Continue digitando para filtrar. |
| `↑` / `↓` e `Enter` | Seleciona e insere uma sugestão. |
| `Esc` | Dispensa as sugestões, fecha a busca ou sai da tela cheia, nessa ordem. |
| `←` / `→` | Alterna entre HTML e CSS quando a aba está em foco. |

**Buscar e substituir** pesquisa texto literal na aba ativa, diferenciando maiúsculas de minúsculas. A barra mostra a posição, o total e o trecho encontrado. Ao trocar de aba, a busca passa a usar o código da nova aba. Deixe o campo de substituição vazio para apagar a ocorrência. **Substituir tudo** pede confirmação e altera apenas a aba ativa. Revise o resultado antes de salvar.

Ative **Prévia ao vivo** para ver o HTML e o CSS atuais sem salvar. Selecione o próprio template ou um dos 30 conteúdos publicados mais recentes dos tipos compatíveis, sem senha. Escolha **Computador** (1280 px), **Tablet** (768 px) ou **Celular** (390 px). A prévia fica ao lado do código em telas largas e abaixo dele quando falta espaço.

Enquanto a prévia estiver aberta, uma pausa de 550 ms na digitação envia os campos ao WordPress para renderizar tags, inclusões e shortcodes. O contexto **Arquivo genérico** permite testar tags de arquivo sem um post individual. A busca, os filtros e a paginação da URL específica devem ser conferidos no site. O quadro bloqueia scripts e envio de formulários. Para verificar interações e o resultado no site, salve e use **Abrir versão salva**. **Salvar como cópia** também usa a última versão salva.

Abaixo do código ficam dois painéis recolhíveis.

- **Inserir lista de posts** — escolhe tipo, categoria (some se o tipo não tiver essa taxonomia), quantidade, ordenação (data mais recente/antiga, título A–Z/Z–A, aleatório) e paginação. O botão insere o bloco `{{loop}}` na posição do cursor; com paginação marcada, insere também `{{pagination}}`.
- **Tags do template** — clique numa tag para inseri-la no cursor. As tags estão agrupadas por contexto (site, post, campo, arquivo). `{{include}}` lista os outros templates publicados; `{{menu}}` lista os locais de menu do tema. Em `{{meta:chave}}`, o editor seleciona `chave` para você só digitar o nome do campo.

Use **Verificar template** para encontrar loops aninhados ou sem fechamento, inclusões indisponíveis e tags desconhecidas no HTML atual. A verificação não altera o código nem impede o salvamento. Quando há filtros de tags personalizados, ela omite os avisos de tags desconhecidas.

Isso não é um page builder: o destino continua sendo HTML. Os painéis só poupam memorizar a sintaxe.

### Tags dinâmicas

| Tag | Retorna | Contexto |
|---|---|---|
| `{{post_title}}` | Título | Post (e cada iteração de `{{loop}}`) |
| `{{post_content}}` | Conteúdo processado | Post |
| `{{post_excerpt}}` | Resumo | Post |
| `{{post_date}}` | Data (formato de Ajustes → Geral) | Post |
| `{{post_author}}` | Nome de exibição do autor | Post |
| `{{post_categories}}` | Links das categorias, separados por vírgula | Post |
| `{{post_tags}}` | Links das tags, separados por vírgula | Post |
| `{{featured_image}}` | URL da imagem destacada (tamanho `full`) | Post |
| `{{permalink}}` | Link permanente | Post |
| `{{meta:chave}}` | Campo personalizado, escapado (`esc_html`; sem campos protegidos) | Post |
| `{{meta_url:chave}}` | Campo como URL segura (`esc_url`, neutraliza `javascript:`) | Post |
| `{{comment_form}}` | Formulário de comentários nativo | Post |
| `{{comments_list}}` | Comentários aprovados (marcação nativa) | Post |
| `{{assets_url}}` | URL da pasta de assets do template | Sempre |
| `{{menu location="primary"}}` | Menu nativo (`<ul>` sem wrapper) | Sempre |
| `{{home_url}}` | URL da página inicial do site | Sempre |
| `{{site_title}}` | Nome do site | Sempre |
| `{{site_tagline}}` | Descrição do site | Sempre |
| `{{current_year}}` | Ano atual localizado | Sempre |
| `{{archive_title}}` | Título do arquivo | Home/arquivo/busca/404 |
| `{{archive_description}}` | Descrição do arquivo | Home/arquivo/busca/404 |
| `{{search_query}}` | Termo buscado | Busca |
| `{{pagination}}` | Navegação entre páginas | Home/arquivo/busca/404 |

### Include

```html
{{include:meu-header}}
<main>...</main>
{{include:meu-footer}}
```

### Loop

```html
{{loop post_type="post" category="noticias" count="5" orderby="date" order="DESC"}}
  <article>
    <h2><a href="{{permalink}}">{{post_title}}</a></h2>
    <p>{{post_excerpt}}</p>
  </article>
{{/loop}}
```

Atributos aceitos: `post_type`, `category`, `tag`, `author`, `s` (busca), `count` (máx. 50), `orderby`, `order`. Em templates de categoria, tag, autor e busca, o loop usa o filtro da URL quando o atributo é omitido. Em arquivos de data, ele segue o ano, o mês e o dia da URL, inclusive no formato compacto `?m=202504`.

### Paginação

Em templates de arquivo, adicione `paged="true"` ao `{{loop}}` e coloque `{{pagination}}` onde a navegação deve aparecer:

```html
{{loop post_type="post" paged="true"}}
  <article>...</article>
{{/loop}}
{{pagination}}
```

Ao marcar a paginação, o editor desativa o campo de quantidade e omite `count`. Assim, o loop acompanha o tamanho da página da consulta principal, até 50 posts. Templates com `count` explícito continuam usando o valor informado.

O `{{pagination}}` usa a consulta principal do WordPress — o número de páginas segue Ajustes → Leitura ("No máximo X posts por página"). Em contextos com uma página só, a tag simplesmente não imprime nada. A navegação sai com a classe `htl-pagination` para você estilizar no CSS do template.

### Assets do template

Salve o template uma vez: o plugin cria `uploads/htl-templates/{slug}/` e mostra o caminho na tela de edição. Envie os arquivos do template pronto (css/js/fonts/imagens) por FTP ou gerenciador de arquivos do host e referencie com a tag:

```html
<link rel="stylesheet" href="{{assets_url}}/css/main.css">
<script src="{{assets_url}}/js/main.js"></script>
```

Um template incluído com `{{include}}` resolve a própria pasta dele — um header/footer reusável é autossuficiente.

### Menus

```html
<nav>
  {{menu location="primary"}}
</nav>
```

Imprime o `<ul>` com as classes nativas do WordPress (`menu`, `menu-item`, `current-menu-item`...), sem wrapper — a `<nav>` e o CSS ficam com o template.

### Regras de exibição

Em Templates HTML → Ajustes, abra “Posts e páginas por regra” e escolha o tipo de conteúdo, a categoria opcional e o template. A primeira regra aplicável vence. Arraste as linhas ou use as setas para colocar categorias específicas antes da regra geral. O painel avisa quando uma regra anterior já cobre a seleção. Salve as alterações para aplicar a ordem.

No editor do post, “Automático” mostra a regra aplicável aos dados salvos e mantém o comportamento da antiga opção “Nenhum”. Escolha um template para substituir a regra ou “Sempre usar o tema” para ignorar todas as regras nesse post.

### Shortcodes

Shortcodes colados no HTML do template são processados como num post normal — é assim que formulários do Contact Form 7, Gravity Forms e similares entram no template. Shortcode não registrado permanece como texto.

## Filtros para desenvolvedores

```php
// Adicionar um post type próprio ao seletor de templates.
add_filter( 'htl_supported_post_types', function ( $types ) {
    $types[] = 'produto';
    return $types;
} );

// Adicionar tags dinâmicas próprias.
add_filter( 'htl_template_tags', function ( $tags, $post_id ) {
    if ( $post_id ) {
        $tags['{{preco}}'] = get_post_meta( $post_id, 'preco', true );
    }
    return $tags;
}, 10, 2 );

// Exclude sticky posts from the top of the list.
add_filter( 'htl_loop_query_args', function ( $args, $atts ) {
    $args['ignore_sticky_posts'] = true;
    return $args;
}, 10, 2 );

// Adicionar condições de arquivo à tela de Ajustes (renderer + labels).
add_filter( 'htl_archive_conditions', function ( $conditions ) {
    $conditions['meu_cpt'] = 'is_post_type_archive';
    return $conditions;
} );
```

## Segurança

O plugin imprime o HTML e o CSS do template sem `esc_html`/`wp_kses` na exibição — a mesma decisão do bloco nativo "HTML personalizado" e do "CSS Adicional" do Customizador. A restrição fica no salvamento:

- Só usuários com a capability `unfiltered_html` (administradores, por padrão, em single-site) podem criar/editar templates — a tela nem aparece para os demais.
- Sem essa permissão, o HTML é filtrado por `wp_kses_post` (a mesma sanitização do conteúdo normal de posts).
- O CSS tem toda marcação HTML removida no salvamento (`wp_strip_all_tags`), impossibilitando fechar a tag `<style>` e injetar HTML.

## Limitações conhecidas

- `{{loop}}` aninhado (um loop dentro de outro) não é suportado — o bloco interno é tratado como texto e o resultado sai quebrado. Use um loop por template, ou componha trechos com `{{include}}`.
- A tag `{{pagination}}` reflete a consulta principal do WordPress; omita `count` ou alinhe seu valor com Ajustes → Leitura pra lista e a navegação coincidirem.
- `paged="true"` só faz sentido quando o loop lista o mesmo conteúdo do contexto atual (template de arquivo); num loop com filtros próprios, a paginação da URL não corresponde ao que ele exibe.
- Cada `{{loop}}` tem teto de 50 posts por página (proteção de servidor). Atributos de consulta avançados (taxonomias customizadas) ficam disponíveis via o filtro `htl_loop_query_args`.
- `{{meta:chave}}` não expõe campos protegidos (`is_protected_meta`, incluindo todo prefixo `_`) nem valores complexos (arrays), e a saída é sempre escapada (`esc_html`; `esc_url` na variante `{{meta_url:chave}}`). Meta de post com senha nunca sai — nem dentro de `{{loop}}`. A resolução roda só no HTML autoriado do template: post content contendo o literal `{{meta:x}}` não injeta resolução.
- Envie os assets por FTP ou pelo gerenciador de arquivos. A importação em lote lê apenas o pacote JSON temporário. Se o slug do template mudar, a pasta muda junto (mova os arquivos).

## Testes e distribuição

Rode `python3 scripts/package.py` para gerar `dist/html-templates-lite.zip`. O pacote inclui as versões locais dos arquivos de produção rastreados pelo Git. Valide com `sh tests/package.sh dist/html-templates-lite.zip`.

Com as dependências do Composer instaladas, rode `composer test` e `node --test tests/admin.test.cjs`. Para testar com WordPress e MariaDB, rode `sh tests/integration/run.sh` com Docker Compose, Python 3 e `unzip`. O teste gera o ZIP, instala o plugin em um site temporário em rede interna, sem publicar portas, e remove os contêineres e o volume ao terminar.

A renderização calcula as tags de post usadas pelo template. Quando há um filtro `htl_template_tags`, ele continua recebendo o mapa completo para poder criar tags derivadas.

## Links

| Recurso | Link |
|---|---|
| Repositório | [GitHub](https://github.com/andermoreira/html-templates-lite) |
| Changelog completo | [readme.txt](./readme.txt) |

## Licença

[GPL-2.0-or-later](https://www.gnu.org/licenses/gpl-2.0.html)
