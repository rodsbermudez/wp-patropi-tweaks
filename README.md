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

### 🔒 Core & Segurança

- **Desativar edição de arquivos** — Bloqueia as capabilities `edit_themes`, `edit_plugins` e `edit_files` para evitar edição direta de código pelo painel.
- **Desativar XML-RPC** — Desativa completamente o `xmlrpc.php` e/ou remove o cabeçalho `X-Pingback`.
- **Ocultar versão do WordPress** — Remove a meta tag `generator` e limpa os parâmetros `?ver=` de scripts e estilos.
- **Limpar `<head>`** — Remove os links desnecessários `RSD` e `WLW Manifest`.
- **Bloquear enumeração de usuários** — Redireciona ou retorna 404 em requisições `/?author=N` para usuários não administradores.
- **Proteger REST API** — Bloqueia acesso anônimo à REST API, com opção de permitir rotas de leitura pública.

### 💬 Spam & Comentários

- **Desativar comentários** — Desativa comentários globalmente ou apenas em posts/páginas.
- **Bloquear `wp-comments-post.php`** — Impede o envio de comentários quando desativados.
- **Ocultar menu de comentários** — Remove o menu do painel administrativo.
- **Limpar spam/lixo/pendentes** — Remove comentários com status `spam`, `trash` ou `0` de forma segura, com contador prévio.

### 🖼️ Media & SVG

- **Habilitar upload de SVG** — Adiciona o mime type `image/svg+xml`.
- **Sanitização rigorosa de SVG** — Remove tags e atributos perigosos (`<script>`, `on*`, `<embed>`, `<object>`, `<iframe>`, `<foreignObject>`, URIs `javascript:`/`data:`/`vbscript:`) antes do upload.
- **Modo light e strict** — Dois níveis de sanitização conforme a necessidade.
- **CSS para biblioteca de mídia** — Exibe SVGs corretamente no admin.

### 🧱 Construtores (Elementor / Divi)

- **Bloqueio seletivo** — Permite bloquear o acesso ao editor do Elementor, Divi Builder ou ambos.
- **Apenas administradores** — Usuários com role inferior a `administrator` não conseguem carregar os builders.

### 📊 Monitoramento do Sistema

- **Tamanho do banco de dados** — Calculado via `information_schema.TABLES`.
- **Tamanho da pasta uploads** — Calculado via `wp_upload_dir()` e `recurse_dirsize()`.
- **Cache via Transient API** — Resultados cacheados para evitar I/O excessivo.
- **Botão "Recalcular"** — Invalida o cache e recalcula os tamanhos.

### 🧹 Diagnóstico e Limpeza do Banco

- Contadores e botões individuais para limpar:
  - Revisões (com opção de manter as últimas N por post)
  - Posts no lixo
  - Rascunhos automáticos
  - Post metas órfãos
  - Comment metas órfãos
  - Transientes expirados
  - Term metas órfãos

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

A interface está organizada em abas:

1. **Core & Segurança** — Ative as proteções de segurança desejadas.
2. **Spam & Comentários** — Configure a desativação de comentários e limpeza de spam.
3. **Media & SVG** — Habilita e configura a sanitização de uploads SVG.
4. **Construtores** — Bloqueie o acesso ao Elementor e/ou Divi Builder.
5. **Monitoramento** — Ative o monitoramento, configure o tempo de cache e utilize o diagnóstico do banco.

Clique em **Salvar Alterações** após fazer qualquer modificação.

---

## Detecção de Conflitos

O plugin possui um sistema que detecta quando outro plugin ou tema já está gerenciando alguma funcionalidade similar (ex: upload de SVG, proteção da REST API, desativação do XML-RPC). Quando um conflito é identificado, um aviso é exibido na aba correspondente, informando o nome do plugin/tema responsável.

---

## Avisos Importantes

- **Sempre faça backup** antes de executar qualquer limpeza no banco de dados.
- As ações de limpeza são irreversíveis.
- A sanitização de SVG remove conteúdo potencialmente perigoso. Recomendamos testar SVGs importantes antes de usar em produção.
- O bloqueio de builders restringe o acesso apenas a usuários com a capability `manage_options`.

---

## Estrutura de Arquivos

```text
wp-patropi-tweaks/
├── wp-patropi-tweaks.php          # Header e bootstrap do plugin
├── includes/
│   ├── class-loader.php            # Carregamento central dos módulos
│   ├── class-conflict-checker.php  # Detecção de conflitos
│   ├── class-core-security.php     # Core & Segurança
│   ├── class-comments-spam.php     # Comentários e Spam
│   ├── class-media-svg.php         # Media & SVG
│   ├── class-builders.php          # Construtores
│   └── class-system-monitor.php    # Monitoramento e diagnóstico
├── admin/
│   ├── class-admin.php             # Interface administrativa
│   ├── css/
│   │   └── admin.css               # Estilos nativos do WP
│   └── js/
│       └── admin.js                # Scripts da interface
├── languages/                      # Diretório para traduções
└── README.md                       # Este arquivo
```

---

## Segurança

- Nenhuma dependência de terceiros.
- Settings API nativa do WordPress.
- Sanitização e validação rigorosa de todas as entradas.
- Nonces em todas as ações destrutivas.
- Verificação de `manage_options` em todas as funcionalidades administrativas.

---

## Licença

GPL-2.0+

---

## Créditos

Desenvolvido por **Patropi**.
