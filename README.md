# WP Patropi Tweaks

Plugin modular e leve de otimizações, segurança e performance para WordPress.

Desenvolvido com foco em **performance absoluta**, **segurança** e **zero dependências de terceiros**. Utiliza exclusivamente a **Settings API nativa do WordPress** e não modifica o core do CMS.

---

## 📋 Sumário

- [Sobre](#sobre)
- [Funcionalidades](#funcionalidades)
- [Requisitos](#requisitos)
- [Instalação](#instalação)
- [Como Usar](#como-usar)
- [Detecção de Conflitos](#detecção-de-conflitos)
- [Avisos Importantes](#avisos-importantes)
- [Estrutura de Arquivos](#estrutura-de-arquivos)
- [Segurança](#segurança)
- [Licença](#licença)

---

## Sobre

O **WP Patropi Tweaks** reúne em um único plugin diversas otimizações comuns que normalmente exigiriam vários plugins separados. Ele foi pensado para quem deseja manter o WordPress limpo, seguro e rápido, sem depender de bibliotecas externas ou frameworks pesados.

Todas as configurações são salvas em uma única opção do banco de dados (`wp_patropi_options`), garantindo eficiência e simplicidade.

---

## Funcionalidades

O plugin é organizado em três seções no menu **WP Patropi**:

### 🔒 Segurança

Reúne quatro áreas de proteção do site:

#### Core & Segurança
- **Desativar edição de arquivos** — Bloqueia as capabilities `edit_themes`, `edit_plugins` e `edit_files`.
- **Desativar XML-RPC** — Desativa o `xmlrpc.php` e/ou remove o cabeçalho `X-Pingback`.
- **Ocultar versão do WordPress** — Remove a meta tag `generator` e limpa os parâmetros `?ver=`.
- **Limpar `<head>`** — Remove os links `RSD` e `WLW Manifest`.
- **Bloquear enumeração de usuários** — Redireciona ou retorna 404 em `/?author=N`.
- **Proteger REST API** — Bloqueia acesso anônimo, com opção de permitir rotas de leitura pública.

#### Spam & Comentários
- **Desativar comentários** — Globalmente ou apenas em posts/páginas.
- **Bloquear `wp-comments-post.php`** — Impede o envio de comentários quando desativados.
- **Ocultar menu de comentários** — Remove o menu do painel.
- **Limpar spam/lixo/pendentes** — Remove comentários com status `spam`, `trash` ou `0`.

#### Media & SVG
- **Habilitar upload de SVG** — Adiciona o mime type `image/svg+xml`.
- **Sanitização rigorosa de SVG** — Remove tags e atributos perigosos antes do upload.
- **Modo light e strict** — Dois níveis de sanitização.
- **CSS para biblioteca de mídia** — Exibe SVGs corretamente no admin.

#### Construtores (Elementor / Divi)
- **Bloqueio seletivo** — Elementor, Divi Builder ou ambos.
- **Apenas administradores** — Usuários sem `manage_options` não acessam os builders.

### 📊 Monitoramento

- **Tamanho do banco de dados** — Calculado via `information_schema.TABLES`.
- **Tamanho da pasta uploads** — Calculado via `wp_upload_dir()` e `recurse_dirsize()`.
- **Cache via Transient API** — Evita I/O excessivo.
- **Botão "Recalcular"** — Invalida o cache e recalcula os tamanhos.

#### 🧹 Diagnóstico e Limpeza do Banco
- Contadores e botões individuais para limpar:
  - Revisões (com opção de manter as últimas N por post)
  - Posts no lixo
  - Rascunhos automáticos
  - Post metas órfãos
  - Comment metas órfãos
  - Transientes expirados
  - Term metas órfãos

### 📜 Logs

- **Descoberta automática** de arquivos de log do WordPress (`wp-content/debug.log`, arquivos `.log`, `error_log`).
- **Leitura segura** das últimas 100 entradas.
- **Classificação por tipo**: Fatal Error, Error, Warning, Notice, Deprecated, Parse Error, Database Error, Stack Trace, Info.
- **Filtro por tipo** em checkboxes, com atualização dinâmica da tabela.

---

## Requisitos

- WordPress 5.6 ou superior
- PHP 7.4 ou superior
- Extensão `DOMDocument` habilitada (para sanitização de SVG)

---

## Instalação

### Via upload manual

1. Faça o download do plugin.
2. Envie a pasta `wp-patropi-tweaks` para `/wp-content/plugins/`.
3. Acesse **Plugins** no painel do WordPress.
4. Ative o **WP Patropi Tweaks**.

### Via Git

```bash
cd wp-content/plugins/
git clone https://github.com/rodsbermudez/wp-patropi-tweaks.git
```

Depois, ative o plugin no painel administrativo do WordPress.

---

## Como Usar

Após ativar o plugin, acesse o menu **WP Patropi** no painel administrativo.

O menu está organizado em três itens:

1. **Segurança**
   - **Core & Segurança** — Ative as proteções de segurança.
   - **Spam & Comentários** — Configure comentários e limpeza.
   - **Media & SVG** — Habilita e configura uploads SVG.
   - **Construtores** — Bloqueie acesso ao Elementor/Divi.

2. **Monitoramento**
   - Ative o monitoramento, configure o cache.
   - Visualize tamanho do banco e uploads.
   - Utilize o diagnóstico e limpeza do banco.

3. **Logs**
   - Selecione um arquivo de log.
   - Filtre por tipo de erro.
   - Visualize as últimas 100 entradas.

Clique em **Salvar Alterações** após fazer qualquer modificação nas páginas de configuração.

---

## Detecção de Conflitos

O plugin detecta quando outro plugin ou tema já está gerenciando alguma funcionalidade similar (ex: upload de SVG, proteção da REST API, desativação do XML-RPC). Quando identificado, um aviso é exibido na seção correspondente, informando o nome do plugin/tema responsável.

---

## Avisos Importantes

- **Sempre faça backup** antes de executar qualquer limpeza no banco de dados.
- As ações de limpeza são irreversíveis.
- A sanitização de SVG remove conteúdo potencialmente perigoso. Teste SVGs importantes antes de usar em produção.
- O bloqueio de builders restringe o acesso apenas a usuários com a capability `manage_options`.
- A leitura de logs é limitada a arquivos dentro de `ABSPATH` e `WP_CONTENT_DIR`.

---

## Estrutura de Arquivos

```text
wp-patropi-tweaks/
├── wp-patropi-tweaks.php             # Header e bootstrap do plugin
├── includes/
│   ├── class-loader.php                # Carregamento central dos módulos
│   ├── class-conflict-checker.php      # Detecção de conflitos
│   ├── class-core-security.php         # Core & Segurança
│   ├── class-comments-spam.php         # Comentários e Spam
│   ├── class-media-svg.php             # Media & SVG
│   ├── class-builders.php              # Construtores
│   ├── class-system-monitor.php        # Monitoramento e diagnóstico
│   └── class-logs.php                  # Logs do WordPress
├── admin/
│   ├── class-admin.php                 # Orquestrador do menu
│   ├── class-admin-field-renderer.php  # Campos reutilizáveis
│   ├── class-admin-security.php        # Página Segurança
│   ├── class-admin-monitor.php         # Página Monitoramento
│   ├── class-admin-logs.php            # Página Logs
│   ├── css/
│   │   └── admin.css                   # Estilos nativos do WP
│   └── js/
│       └── admin.js                    # Scripts da interface
├── languages/                          # Diretório para traduções
└── README.md                           # Este arquivo
```

---

## Segurança

- Nenhuma dependência de terceiros.
- Settings API nativa do WordPress.
- Sanitização e validação rigorosa de todas as entradas.
- Nonces em todas as ações destrutivas.
- Verificação de `manage_options` em todas as funcionalidades administrativas.
- Leitura de logs restrita a caminhos permitidos, com proteção contra path traversal.

---

## Licença

GPL-2.0+

---

## Créditos

Desenvolvido por **Patropi**.
