<?php

declare(strict_types=1);

namespace App\MCP\Tools;

use RuntimeException;
use Exception;
use InvalidArgumentException;
use App\Sulu\Block\BlockTypeRegistry;
use App\Sulu\Service\MediaService;
use App\Sulu\Service\PageService;
use App\Sulu\Service\RedirectService;
use App\Sulu\Service\SnippetService;
use KLP\KlpMcpServer\Services\ProgressService\ProgressNotifierInterface;
use KLP\KlpMcpServer\Services\ToolService\Annotation\ToolAnnotation;
use KLP\KlpMcpServer\Services\ToolService\StreamableToolInterface;
use KLP\KlpMcpServer\Services\ToolService\Result\TextToolResult;
use KLP\KlpMcpServer\Services\ToolService\Result\ToolResultInterface;
use KLP\KlpMcpServer\Services\ToolService\Schema\PropertyType;
use KLP\KlpMcpServer\Services\ToolService\Schema\SchemaProperty;
use KLP\KlpMcpServer\Services\ToolService\Schema\StructuredSchema;

/**
 * MCP Tool for Sulu CMS page and block operations.
 *
 * ARCHITECTURE NOTE - DIRECT DATABASE BY DESIGN:
 * ==============================================
 * This tool uses PageService which operates via direct DBAL queries to the
 * phpcr_nodes table, NOT via Sulu's DocumentManager.
 *
 * This is intentional - MCP runs as a long-lived process where DocumentManager
 * causes connection timeouts, entity state corruption, and "MySQL server has
 * gone away" errors. DO NOT refactor to use DocumentManager.
 *
 * @see PageService For the actual database operations
 * @see llms.txt For full architecture documentation
 */
class SuluPagesTool implements StreamableToolInterface
{
    public function __construct(
        private readonly PageService $pageService,
        private readonly BlockTypeRegistry $blockTypeRegistry,
        private readonly SnippetService $snippetService,
        private readonly MediaService $mediaService,
        private readonly ?RedirectService $redirectService = null,
    ) {
    }

    public function isStreaming(): bool
    {
        return false;
    }

    public function setProgressNotifier(ProgressNotifierInterface $progressNotifier): void
    {
        // Not used for non-streaming tool
    }

    public function getName(): string
    {
        return 'sulu_pages';
    }

    public function getDescription(): string
    {
        $canonicalExample = $this->encodeExample($this->blockTypeRegistry->getExample('headline-paragraphs'));

        return 'Sulu CMS pages. Actions: list, get, get_structure, get_block, create_page, copy_page, update_page_title, update_excerpt, update_seo, update_training_data, switch_template, add_block, update_block, update_blocks, append_to_block, move_block, remove_block, remove_blocks, delete_page, delete_pages, list_references, publish, unpublish, list_block_types, get_block_schema, list_snippets, get_snippet_schema, create_snippet, update_snippet, publish_snippet, delete_snippet, list_snippet_areas, set_default_snippet, list_media, upload_media, update_media, list_collections, clear_cache, route_health, list_history_routes, check_url, update_resource_locator, move_page, list_redirects, create_redirect, update_redirect, delete_redirect. ' .
            'RESPONSE CONTROL: All write actions (add_block, update_block, update_blocks, append_to_block, move_block, remove_block, remove_blocks) return compact block metadata only (position, type, headline). No full block content in write responses. ' .
            'READ ACTIONS: get returns full page with all block content. get_structure returns lightweight page metadata + block overview without content. get_block returns single block at given position with full content. ' .
            'DRAFT/PUBLISH WORKFLOW: Content edit actions (add_block, update_block, update_blocks, append_to_block, move_block, remove_block, remove_blocks, update_page_title, update_excerpt, update_seo, update_training_data, switch_template) write the DRAFT workspace only: they touch i18n:<locale>-changed and mark the page as having unpublished changes, but the live website is untouched. Pass publish:"true" on the edit to run Sulu\'s real publish afterwards, or call action=publish separately once all edits are done - the publish copies the draft to live, sets the published date and refreshes routes. Draft-only responses contain published:false and a nextAction hint; the website shows changes only after publish. ' .
            'EFFICIENCY: 1) Start with get_structure to understand page layout. 2) Use get_block to read specific blocks. 3) Use update_blocks for multiple changes in one call. 4) Use remove_blocks for multiple deletions. 5) Only use full get when you need complete page content. ' .
            'CREATE PAGE: parentPath, title, resourceSegment required. Optional: seoTitle, seoDescription, excerptTitle, excerptDescription, excerptImage (media ID), publish. Fails with "Page already exists at: <path>" when the resource segment is taken — run list with pathPrefix set to the parent path first and inspect the result instead of retrying. ' .
            'COPY PAGE: sourcePath + title + resourceSegment. Copies all blocks and inherits excerpt from source. ' .
            'UPDATE EXCERPT: path + excerptTitle/excerptDescription/excerptImage. Excerpts are teaser metadata shown in listing pages, subpages-overview blocks, and social sharing previews. ' .
            'UPDATE PAGE TITLE: path + title. Updates the page title. ' .
            'DELETE PAGE - safe removal; page goes to Sulu trash (recoverable via admin only). WORKFLOW (follow exactly): 1) dryRun: {"action":"delete_page","path":"/cmf/example/contents/foo","confirm":"/cmf/example/contents/foo","dryRun":"true"} 2) read response.checks (all "pass") and response.descendantCount 3) execute: same call with "dryRun":"false"; if descendantCount>0 add "children":"cascade","expectedChildCount":<descendantCount from step 2> or "children":"reparent". REQUIRED: path, confirm (confirm MUST byte-for-byte equal path). ERRORS return nextAction field - follow it (e.g. page_published -> unpublish first, references_present -> call list_references first). ON SUCCESS: returns uuid, trashId, cacheCleared=true. ' .
            'DELETE PAGES - batch safe removal (max 10). WORKFLOW: 1) dryRun: {"action":"delete_pages","paths":"[\"/cmf/.../a\",\"/cmf/.../b\"]","confirm":"[\"/cmf/.../a\",\"/cmf/.../b\"]","dryRun":"true"} 2) read response.preconditions (all success=true) 3) execute: same paths and confirm with "dryRun":"false". REQUIRED: paths (JSON array), confirm (a JSON array containing exactly the same paths in the same order - any valid JSON encoding is accepted, escaped or unescaped slashes). RULE: a path is deletable in batch only when every direct child is also listed in paths. Paths are sorted deepest-first internally. All-or-nothing: any failure deletes nothing. ' .
            'LIST REFERENCES - incoming-reference report. {"action":"list_references","path":"/cmf/example/contents/foo"}. Returns every page/snippet that points at the target via page-teaser, subpages-overview dataSource, or a sulu-link in rich text. Use before delete (to satisfy the references_present check) or before rename. ' .
            'ROUTE HEALTH: list and get_structure return draftUrl, liveUrl and routeHealth {draft, live, references, activeRoutes, healthy} per page. draft/live = ok|missing|mismatch|none (none = unpublished, no route expected). Sulu creates route nodes only on publish; a published page needs an active route in BOTH workspaces plus a reference row, otherwise child pages get a wrong URL prefix. Anything not healthy: run bin/console nca:routes:repair --dry-run first. route_health + path returns the full report with every route node. ' .
            "URLS AND ROUTES: create_page, copy_page, publish, update_resource_locator and move_page run Sulu's DocumentManager in a fresh process, so Sulu writes the routes in both workspaces and keeps old URLs as 301 history routes. Each response contains draftUrl, liveUrl, routeHealth and historyRoutes; success=false with reason when the route check after the write fails. " .
            'UPDATE RESOURCE LOCATOR: {"action":"update_resource_locator","path":"/cmf/example/contents/glossare/nca-glossar-ki-modelle/krea","resourceSegment":"/krea-2","publish":"true"}. resourceSegment is the last URL part only (leading slash). Old URL becomes a history route (301). Fails with resource_locator_taken naming the conflicting page. Without publish only the draft changes. ' .
            'MOVE PAGE: {"action":"move_page","path":"/cmf/example/contents/glossare/a/krea","targetParentPath":"/cmf/example/contents/glossare/b","publish":"true"}. Optional resourceSegment renames the slug in the same step. New URL is always <parent URL>/<segment>; all old URLs (draft and live) become history routes; response lists oldUrls and newUrl. Fails with parent_missing_draft_route when the target parent has no active draft route (publish the parent or run nca:routes:repair). Children move with the page. ' .
            'REDIRECTS (SuluRedirectBundle, re_redirect_routes; for URLs that no page owns any more: deleted pages, cross-section moves, external targets, 410 gone). Moving a page or changing its URL creates 301 history routes automatically - no redirect needed. list_redirects: optional sourcePrefix, target, statusCode, limit (newest first). create_redirect: source (path incl. locale, e.g. /de/glossare/old) + target (path or absolute URL) + statusCode (301 default, 302, 307, 308, 410 without target); bulk: redirects = JSON array of up to 50 {source,target,statusCode}. Valid entries are created, invalid ones come back in failed with a reason. Refused with source_is_active_route when a live page answers on source. warnings[].finalTarget appears when target is itself redirected - prefer the final target. update_redirect: id + changed fields (source, target, statusCode, enabled). delete_redirect: id + confirm (confirm must equal id). ' .
            'LIST HISTORY ROUTES: list_history_routes + path. Every route of the page in both workspaces: url, workspace, history (true = old URL answering 301 to target), target. ' .
            'CHECK URL: check_url + url (public path incl. locale, e.g. /de/glossare/krea-2). Reports how the website answers: type page (uuid, path, duplicate=true when the page has a newer URL), history_redirect (301 + target), redirect_bundle (statusCode + target from SuluRedirectBundle) or not_found. ' .
            'DEFAULT BLOCK: headline-paragraphs for ALL content, canonical example (same as list_block_types): ' . $canonicalExample . '. ' .
            'OTHER BLOCKS: faq, table, feature, hero, contact, cta-button, image-gallery, page-teaser. ' .
            'PAGE-TEASER: page (UUID of target page, required), headline maps to buttonText, content maps to showImage ("1" or "0"). Example: blockType "page-teaser", page "uuid-of-target-page". ' .
            'HTML-RAW: blockType "html-raw", html "<iframe src=...></iframe>". For YouTube embeds, custom HTML, and iframes. ' .
            'FAQ: entries always via the items parameter (auto-mapped per block type): add_block/append_to_block/update_block with blockType "faq" take items [{"type":"items","headline":"Question?","subline":"Answer"}]. Only update_blocks accepts the faqs key directly. ' .
            'BATCH OPERATIONS: remove_blocks with positions JSON array (auto-sorted highest-first). update_blocks with updates JSON array (max 10, each with position + data). ' .
            'SUBPAGES-OVERVIEW: dataSource (UUID of source page) is auto-detected from parent page if omitted. Optional: includeSubFolders (default true). LOADING BEHAVIOR: default is progressive loading — load-more button "Mehr zeigen 6/24" renders the first 6 cards, each click reveals 6 more, button disappears when all are visible. Set disableLoading "true" to render all items at once without the button (recommended for overview pages). ' .
            BlockTypeRegistry::FIELD_TYPES_RULE . ' ' .
            'Languages: php, bash, javascript, html, css, xml, yaml, json. AVOID: <pre><code> in HTML, <?php tags. ' .
            'UPLOAD MEDIA: upload_media + title + sourceUrl (URL to download) or filePath (server path). Optional: collectionId (default: 1), filename (custom SEO filename with extension). Returns media ID for use in blocks/excerpts. ' .
            'UPDATE MEDIA: update_media + mediaId + title. Updates the alt-text/title of an existing media item. Use list_media to find IDs. ' .
            'LIST COLLECTIONS: list_collections returns all media collections with IDs for upload_media collectionId parameter. ' .
            'SNIPPETS WORKFLOW: 1) get_snippet_schema 2) create_snippet publish=false (draft) 3) publish_snippet 4) set_default_snippet for area snippets or add_block blockType=workshop-offer offer=<uuid> for offers. ' .
            'GET SNIPPET SCHEMA: get_snippet_schema + snippetType. Returns every property with suluType, writeType, required, writable, select options, blocks with minOccurs/maxOccurs and nested item types, and the snippet areas of the type. Unknown type lists availableTypes. ' .
            'CREATE SNIPPET: create_snippet + snippetType + title + data (JSON object). Scalars keyed by name, blocks as item arrays: {"eyebrow":"Workshop","headline":"KI-Workshop","text":"<p>…</p>","contact":41,"targetPage":"page-uuid","buttonText":"Jetzt anfragen","steps":[{"type":"step","title":"Setup","text":"…","optional":false},{"title":"Praxis","text":"…"}]}. All required properties must be set; unknown, missing or invalid properties fail with a message naming the property. Optional publish ("true" default, "false" = draft only), locale. Returns uuid, path, template, published. ' .
            'UPDATE SNIPPET: update_snippet + uuid (or snippet path) + data (JSON object, only given properties change; blocks are replaced wholesale). Optional publish ("true" default, "false" keeps the change in the draft). Returns the updated content. ' .
            'PUBLISH SNIPPET: publish_snippet + uuid. Publishes the draft and invalidates the cache of pages that use it. ' .
            'LIST SNIPPET AREAS: list_snippet_areas. Returns each webspace snippet area with key, snippetType, title and the assigned snippet {uuid,title} or null. ' .
            'SET DEFAULT SNIPPET: set_default_snippet + area + uuid (snippet uuid, or null to clear). The snippet type must match the area type (e.g. area workshop_facts needs a workshop_facts snippet). ' .
            'DELETE SNIPPET: {"action":"delete_snippet","uuid":"<uuid>","confirm":"<uuid>","dryRun":"true"} lists referencing page blocks and areas without deleting. Then repeat with "dryRun":"false". Fails with references_present (follow nextAction) while any page block or area uses the snippet. Hard delete, no trash - the dry run returns the content as backup.';
    }

    /**
     * @param array<mixed>|null $example
     */
    private function encodeExample(?array $example): string
    {
        if ($example === null) {
            return '[]';
        }

        return json_encode($example, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[]';
    }

    public function getInputSchema(): StructuredSchema
    {
        return new StructuredSchema(
            new SchemaProperty(
                name: 'action',
                type: PropertyType::STRING,
                description: 'Action to perform. Values: list, get, get_structure, get_block, create_page, copy_page, update_page_title, update_excerpt, update_seo, update_training_data, switch_template, add_block, update_block, update_blocks, append_to_block, move_block, remove_block, remove_blocks, delete_page, delete_pages, list_references, publish, unpublish, list_block_types, get_block_schema, list_snippets, get_snippet_schema, create_snippet, update_snippet, publish_snippet, delete_snippet, list_snippet_areas, set_default_snippet, list_media, upload_media, update_media, list_collections, clear_cache, route_health, list_history_routes, check_url, update_resource_locator, move_page, list_redirects, create_redirect, update_redirect, delete_redirect',
                required: true
            ),
            new SchemaProperty(
                name: 'path',
                type: PropertyType::STRING,
                description: 'Page path, e.g. /cmf/example/contents/glossare/nca-php-glossar/phpunit',
                required: false
            ),
            new SchemaProperty(
                name: 'pathPrefix',
                type: PropertyType::STRING,
                description: 'For "list" action: filter pages by path prefix, e.g. /cmf/example/contents/glossare',
                required: false
            ),
            new SchemaProperty(
                name: 'sourcePath',
                type: PropertyType::STRING,
                description: 'For copy_page: PHPCR path of source page to copy from',
                required: false
            ),
            new SchemaProperty(
                name: 'locale',
                type: PropertyType::STRING,
                description: 'Language code: de or en (default: de)',
                required: false
            ),
            new SchemaProperty(
                name: 'blockType',
                type: PropertyType::STRING,
                description: 'Block type for add_block. Any type from list_block_types, e.g. headline-paragraphs (with items), hl-des, text, image, code, quote, video, html-raw, page-teaser, faq, workshop-offer (needs offer).',
                required: false
            ),
            new SchemaProperty(
                name: 'headline',
                type: PropertyType::STRING,
                description: 'Block headline text',
                required: false
            ),
            new SchemaProperty(
                name: 'content',
                type: PropertyType::STRING,
                description: 'Simple block content (HTML). Use "items" instead for blocks with mixed text and code. For blocks with a description field (hl-des, hero, feature, ...) this is stored as the description',
                required: false
            ),
            new SchemaProperty(
                name: 'description',
                type: PropertyType::STRING,
                description: 'Rich-text description of a block (add_block, update_block). For hl-des and other description blocks this is the field content maps to',
                required: false
            ),
            new SchemaProperty(
                name: 'items',
                type: PropertyType::STRING,
                description: 'JSON array of items — the entry parameter for add_block, append_to_block and update_block (auto-mapped per block type; only update_blocks takes the native keys faqs/rows/flags/cards). For headline-paragraphs: [{"type":"description","description":"Text"},{"type":"code","code":"...","language":"php"}]. For FAQ blocks: [{"type":"items","headline":"Question?","subline":"Answer"}]. For table: [{"col1":"...","col2":"..."}]',
                required: false
            ),
            new SchemaProperty(
                name: 'position',
                type: PropertyType::INTEGER,
                description: 'Block position (0-based index). For add_block: where to insert. For update_block/remove_block/append_to_block: which block to modify',
                required: false
            ),
            new SchemaProperty(
                name: 'from_position',
                type: PropertyType::INTEGER,
                description: 'For move_block: source position (0-based)',
                required: false
            ),
            new SchemaProperty(
                name: 'to_position',
                type: PropertyType::INTEGER,
                description: 'For move_block: target position (0-based)',
                required: false
            ),
            new SchemaProperty(
                name: 'parentPath',
                type: PropertyType::STRING,
                description: 'For create_page: Parent page PHPCR path, e.g. /cmf/example/contents/glossare',
                required: false
            ),
            new SchemaProperty(
                name: 'title',
                type: PropertyType::STRING,
                description: 'For create_page/update_page_title: Page title',
                required: false
            ),
            new SchemaProperty(
                name: 'resourceSegment',
                type: PropertyType::STRING,
                description: 'For create_page: URL slug starting with /, e.g. /my-page (only lowercase letters, numbers, hyphens)',
                required: false
            ),
            new SchemaProperty(
                name: 'seoTitle',
                type: PropertyType::STRING,
                description: 'For create_page/update_seo: SEO meta title (max 60 chars recommended)',
                required: false
            ),
            new SchemaProperty(
                name: 'seoDescription',
                type: PropertyType::STRING,
                description: 'For create_page/update_seo: SEO meta description (max 155 chars recommended)',
                required: false
            ),
            new SchemaProperty(
                name: 'seoKeywords',
                type: PropertyType::STRING,
                description: 'For update_seo: Comma-separated SEO keywords',
                required: false
            ),
            new SchemaProperty(
                name: 'publish',
                type: PropertyType::STRING,
                description: 'For create_page: Publish immediately after creation - "true" or "false" (default: "false"). For content edit actions (add_block, update_block, update_blocks, append_to_block, move_block, remove_block, remove_blocks, update_page_title, update_excerpt, update_seo, update_training_data, switch_template): "true" runs Sulu\'s real publish after the edit; "false" (default) keeps the change in the draft - call action=publish separately to go live. For create_snippet / update_snippet: "true" (default) writes live, "false" keeps it as draft.',
                required: false
            ),
            new SchemaProperty(
                name: 'excerptTitle',
                type: PropertyType::STRING,
                description: 'For create_page/copy_page/update_excerpt: Excerpt title for preview cards and listing pages',
                required: false
            ),
            new SchemaProperty(
                name: 'excerptDescription',
                type: PropertyType::STRING,
                description: 'For create_page/copy_page/update_excerpt: Excerpt description for preview cards and listing pages',
                required: false
            ),
            new SchemaProperty(
                name: 'excerptImage',
                type: PropertyType::INTEGER,
                description: 'For create_page/copy_page/update_excerpt: Media ID for excerpt image, e.g. 993 (use list_media to find IDs)',
                required: false
            ),
            new SchemaProperty(
                name: 'snippets',
                type: PropertyType::STRING,
                description: 'For contact block: JSON array of snippet UUIDs to reference, e.g. ["uuid1", "uuid2"]',
                required: false
            ),
            new SchemaProperty(
                name: 'organisation',
                type: PropertyType::STRING,
                description: 'For team/consultant blocks: JSON array of contact refs, e.g. ["c7","c41"]. Bare numeric ids are automatically prefixed with c.',
                required: false
            ),
            new SchemaProperty(
                name: 'page',
                type: PropertyType::STRING,
                description: 'For page-teaser block: UUID of the target page to link to',
                required: false
            ),
            new SchemaProperty(
                name: 'text',
                type: PropertyType::STRING,
                description: 'For cta-button block: Primary button text',
                required: false
            ),
            new SchemaProperty(
                name: 'target',
                type: PropertyType::STRING,
                description: 'For create_redirect/update_redirect: redirect target, path incl. locale (/de/glossare/new) or absolute URL. Omit for statusCode 410. For list_redirects: filter by exact target.',
                required: false
            ),
            new SchemaProperty(
                name: 'statusCode',
                type: PropertyType::INTEGER,
                description: 'For create_redirect/update_redirect/list_redirects: 301 (default), 302, 307, 308 or 410 (gone, no target)',
                required: false
            ),
            new SchemaProperty(
                name: 'sourceHost',
                type: PropertyType::STRING,
                description: 'For create_redirect/update_redirect: optional host the redirect is limited to; omit for all hosts',
                required: false
            ),
            new SchemaProperty(
                name: 'enabled',
                type: PropertyType::STRING,
                description: 'For create_redirect/update_redirect: "true" (default) or "false"',
                required: false
            ),
            new SchemaProperty(
                name: 'id',
                type: PropertyType::STRING,
                description: 'For update_redirect/delete_redirect: redirect id from list_redirects',
                required: false
            ),
            new SchemaProperty(
                name: 'redirects',
                type: PropertyType::STRING,
                description: 'For create_redirect bulk mode: JSON array of up to 50 objects {"source":"/de/a","target":"/de/b","statusCode":301}',
                required: false
            ),
            new SchemaProperty(
                name: 'sourcePrefix',
                type: PropertyType::STRING,
                description: 'For list_redirects: only redirects whose source starts with this, e.g. /de/glossare',
                required: false
            ),
            new SchemaProperty(
                name: 'targetParentPath',
                type: PropertyType::STRING,
                description: 'For move_page: PHPCR path of the new parent page, e.g. /cmf/example/contents/glossare/nca-glossar-ki-modelle',
                required: false
            ),
            new SchemaProperty(
                name: 'url',
                type: PropertyType::STRING,
                description: 'For cta-button/quote block: Primary button URL or quote source URL. For check_url: public path including locale, e.g. /de/glossare/nca-glossar-ki-modelle/krea-2',
                required: false
            ),
            new SchemaProperty(
                name: 'role',
                type: PropertyType::STRING,
                description: 'For quote block: Author role/title, e.g. "CEO Anthropic"',
                required: false
            ),
            new SchemaProperty(
                name: 'source',
                type: PropertyType::STRING,
                description: 'For quote block: Publication source, e.g. "via Business Punk". For create_redirect/update_redirect: source path incl. locale, e.g. /de/glossare/ki-tools-2026/krea-2',
                required: false
            ),
            new SchemaProperty(
                name: 'date',
                type: PropertyType::STRING,
                description: 'For quote block: Publication date, e.g. "28. Januar 2026". For update_training_data action (training-detail pages only): the rich-text scheduling note, e.g. "12. bis 13. Maerz 2026, 09:00-17:00 Uhr". Pass null to clear.',
                required: false
            ),
            new SchemaProperty(
                name: 'texttwo',
                type: PropertyType::STRING,
                description: 'For cta-button block: Secondary button text',
                required: false
            ),
            new SchemaProperty(
                name: 'urltwo',
                type: PropertyType::STRING,
                description: 'For cta-button block: Secondary button URL',
                required: false
            ),
            new SchemaProperty(
                name: 'snippetType',
                type: PropertyType::STRING,
                description: 'For list_snippets: filter by snippet type (e.g. "contact", "workshop_offer"). Required for create_snippet and get_snippet_schema.',
                required: false
            ),
            new SchemaProperty(
                name: 'blockTypeName',
                type: PropertyType::STRING,
                description: 'For get_block_schema action: name of the block type to get schema for (e.g. "faq", "headline-paragraphs")',
                required: false
            ),
            new SchemaProperty(
                name: 'paymenturl',
                type: PropertyType::STRING,
                description: 'For update_training_data action (training-detail pages only): booking/payment URL. Pass null to clear.',
                required: false
            ),
            new SchemaProperty(
                name: 'trainerItems',
                type: PropertyType::STRING,
                description: 'For update_training_data action (training-detail pages only): JSON array of trainer contact refs, e.g. ["c1","c38"]. Bare numeric ids are prefixed with "c" automatically. Replaces the whole list.',
                required: false
            ),
            new SchemaProperty(
                name: 'factItems',
                type: PropertyType::STRING,
                description: 'For update_training_data action (training-detail pages only): JSON array of fact entries, e.g. [{"headline":"Teilnehmer","description":"Max. 6 Personen"}]. description is rich text. Replaces the whole list.',
                required: false
            ),
            new SchemaProperty(
                name: 'template',
                type: PropertyType::STRING,
                description: 'Optional page template, default "tailwind". For create_page: which template the new page gets. For switch_template: the template to move an existing page to (required there; only "tailwind" and "training-detail" are supported, and the switch is lossless - blocks and template-specific fields are kept, so switching back restores the page). For copy_page: overrides the source template, which is otherwise inherited. For list_block_types and get_block_schema: which template\'s block set to describe. Block type NAMES are reused across templates with DIFFERENT fields - on a "training-detail" page, quote is headline/description/name/company, not text/author/source - so pass template="training-detail" before editing a training page. Block-editing actions detect the page template automatically.',
                required: false
            ),
            new SchemaProperty(
                name: 'search',
                type: PropertyType::STRING,
                description: 'For list_media action: search term to filter media by title or filename',
                required: false
            ),
            new SchemaProperty(
                name: 'collectionId',
                type: PropertyType::INTEGER,
                description: 'For list_media/upload_media action: filter by or upload to collection ID',
                required: false
            ),
            new SchemaProperty(
                name: 'mediaId',
                type: PropertyType::INTEGER,
                description: 'For update_media action: ID of the media item to update',
                required: false
            ),
            new SchemaProperty(
                name: 'limit',
                type: PropertyType::INTEGER,
                description: 'For list_media action: maximum number of results (default: 50)',
                required: false
            ),
            new SchemaProperty(
                name: 'offset',
                type: PropertyType::INTEGER,
                description: 'For list_media action: pagination offset (default: 0)',
                required: false
            ),
            new SchemaProperty(
                name: 'image',
                type: PropertyType::STRING,
                description: 'For hero/image blocks: media ID or JSON, e.g. "42" or "{\"ids\":[42]}". The image block takes several IDs and renders them side by side in that order, e.g. "{\"ids\":[1929,1930]}"',
                required: false
            ),
            new SchemaProperty(
                name: 'images',
                type: PropertyType::STRING,
                description: 'For heroslider block: JSON array of media IDs, e.g. "[100, 101, 102]"',
                required: false
            ),
            new SchemaProperty(
                name: 'sourceUrl',
                type: PropertyType::STRING,
                description: 'For upload_media action: URL to download image from (http/https only)',
                required: false
            ),
            new SchemaProperty(
                name: 'filePath',
                type: PropertyType::STRING,
                description: 'For upload_media action: local server path to image file',
                required: false
            ),
            new SchemaProperty(
                name: 'filename',
                type: PropertyType::STRING,
                description: 'For upload_media action: custom filename for SEO, e.g. "php-glossar-phpunit-2026.png". Include extension. If omitted, derived from URL or file path',
                required: false
            ),
            new SchemaProperty(
                name: 'dataSource',
                type: PropertyType::STRING,
                description: 'For subpages-overview block: UUID of the source page whose subpages to display',
                required: false
            ),
            new SchemaProperty(
                name: 'includeSubFolders',
                type: PropertyType::STRING,
                description: 'For subpages-overview block: include nested subfolders - "true" (default) or "false"',
                required: false
            ),
            new SchemaProperty(
                name: 'disableLoading',
                type: PropertyType::STRING,
                description: 'For subpages-overview block: "true" disables progressive loading (load-more button "Mehr zeigen 6/24") and shows all items at once — use for overview pages; "false" (default) shows first 6 cards with the button revealing 6 more per click',
                required: false
            ),
            new SchemaProperty(
                name: 'columnheader1',
                type: PropertyType::STRING,
                description: 'For table block: First column header text',
                required: false
            ),
            new SchemaProperty(
                name: 'columnheader2',
                type: PropertyType::STRING,
                description: 'For table block: Second column header text',
                required: false
            ),
            new SchemaProperty(
                name: 'columnheader3',
                type: PropertyType::STRING,
                description: 'For table block: Third column header text',
                required: false
            ),
            new SchemaProperty(
                name: 'author',
                type: PropertyType::STRING,
                description: 'For quote block: Author name, e.g. "Dario Amodei"',
                required: false
            ),
            new SchemaProperty(
                name: 'html',
                type: PropertyType::STRING,
                description: 'For html-raw block: Raw HTML content (iframes, embeds, custom HTML). Required when blockType is html-raw.',
                required: false
            ),
            new SchemaProperty(
                name: 'positions',
                type: PropertyType::STRING,
                description: 'For remove_blocks: JSON array of positions to remove, e.g. [7, 5, 3]. Auto-sorted highest-first.',
                required: false
            ),
            new SchemaProperty(
                name: 'updates',
                type: PropertyType::STRING,
                description: 'For update_blocks: JSON array of update objects with position, headline, items, image (e.g. {"position":0,"image":{"ids":[1929,1930]}}). Max 10 per call.',
                required: false
            ),
            new SchemaProperty(
                name: 'confirm',
                type: PropertyType::STRING,
                description: 'REQUIRED for delete_page/delete_pages/delete_snippet/delete_redirect. Safety token. delete_snippet: confirm == uuid. delete_redirect: confirm == id. delete_page: confirm == path (e.g. confirm="/cmf/example/contents/foo"). delete_pages: confirm is a JSON array containing exactly the same paths in the same order (any valid JSON encoding accepted). Any mismatch aborts.',
                required: false
            ),
            new SchemaProperty(
                name: 'children',
                type: PropertyType::STRING,
                description: 'delete_page child-page policy. Pick by reading dryRun.descendantCount: "reject" (default) if 0 or to abort on any children; "cascade" if descendantCount>0 and you want the whole subtree gone (requires expectedChildCount=descendantCount); "reparent" to move children to the deleted page\'s parent (preserves them).',
                required: false
            ),
            new SchemaProperty(
                name: 'expectedChildCount',
                type: PropertyType::INTEGER,
                description: "REQUIRED when children=cascade. Copy this verbatim from the dryRun response's descendantCount field. Server aborts if it does not match - re-run dryRun if the tree changed.",
                required: false
            ),
            new SchemaProperty(
                name: 'dryRun',
                type: PropertyType::STRING,
                description: 'delete_page/delete_pages/delete_snippet. Pass "true" to run every check and return the report (with nextAction hint) WITHOUT deleting anything. ALWAYS do this first. Then call again with "false" (or omit) to execute.',
                required: false
            ),
            new SchemaProperty(
                name: 'paths',
                type: PropertyType::STRING,
                description: 'REQUIRED for delete_pages. JSON array of PHPCR paths, max 10. Example: "[\"/cmf/example/contents/a\",\"/cmf/example/contents/a/b\"]". Sorted deepest-first internally. A path is deletable in the batch only when every direct child is also listed.',
                required: false
            ),
            new SchemaProperty(
                name: 'uuid',
                type: PropertyType::STRING,
                description: 'For update_snippet / publish_snippet / delete_snippet / set_default_snippet: UUID (or PHPCR path, e.g. /cmf/snippets/workshop_offer/my-snippet) of the target snippet. set_default_snippet accepts null to clear the area. Use list_snippets to find UUIDs.',
                required: false
            ),
            new SchemaProperty(
                name: 'data',
                type: PropertyType::STRING,
                description: 'For create_snippet / update_snippet: JSON object of snippet property values, field names from get_snippet_schema. Scalars keyed by name (text_line/text_editor: string, checkbox: bool, single_contact_selection: contact id, single_page_selection: page UUID, page_selection: JSON array of page UUIDs, single_select: one of options), blocks as item arrays: "steps": [{"type":"step","title":"…","text":"…","optional":false}]. Blocks are replaced wholesale on update.',
                required: false
            ),
            new SchemaProperty(
                name: 'area',
                type: PropertyType::STRING,
                description: 'For set_default_snippet: snippet area key from list_snippet_areas (e.g. workshop_facts). The snippet is set as the webspace default for this area.',
                required: false
            ),
            new SchemaProperty(
                name: 'offer',
                type: PropertyType::STRING,
                description: 'For add_block / update_block with blockType workshop-offer: UUID of a workshop_offer snippet (list_snippets snippetType=workshop_offer). Other snippet types are rejected.',
                required: false
            ),
        );
    }

    public function getAnnotations(): ToolAnnotation
    {
        return new ToolAnnotation();
    }

    /**
     * @param array<string, mixed> $arguments
     */
    public function execute(array $arguments): ToolResultInterface
    {
        $action = $arguments['action'] ?? 'list';
        $locale = $arguments['locale'] ?? 'de';

        return match ($action) {
            'list' => $this->listPages($arguments['pathPrefix'] ?? '/cmf/example/contents', $locale),
            'get' => $this->getPage($arguments['path'] ?? '', $locale),
            'get_structure' => $this->getPageStructure($arguments['path'] ?? '', $locale),
            'get_block' => $this->getBlock($arguments, $locale),
            'create_page' => $this->createPage($arguments, $locale),
            'copy_page' => $this->copyPageAction($arguments, $locale),
            'update_page_title' => $this->updatePageTitleAction($arguments, $locale),
            'update_excerpt' => $this->updateExcerptAction($arguments, $locale),
            'update_seo' => $this->updateSeoAction($arguments, $locale),
            'update_training_data' => $this->updateTrainingDataAction($arguments, $locale),
            'switch_template' => $this->switchTemplateAction($arguments, $locale),
            'add_block' => $this->addBlock($arguments, $locale),
            'update_block' => $this->updateBlock($arguments, $locale),
            'append_to_block' => $this->appendToBlock($arguments, $locale),
            'move_block' => $this->moveBlock($arguments, $locale),
            'remove_block' => $this->removeBlock($arguments, $locale),
            'remove_blocks' => $this->removeBlocksBatch($arguments, $locale),
            'update_blocks' => $this->updateBlocksBatch($arguments, $locale),
            'delete_page' => $this->deletePageAction($arguments, $locale),
            'delete_pages' => $this->deletePagesAction($arguments, $locale),
            'list_references' => $this->listReferencesAction($arguments, $locale),
            'publish' => $this->publishPage($arguments['path'] ?? '', $locale),
            'unpublish' => $this->unpublishPage($arguments['path'] ?? '', $locale),
            'list_block_types' => $this->listBlockTypes($arguments['template'] ?? null),
            'get_block_schema' => $this->getBlockSchema($arguments['blockTypeName'] ?? '', $arguments['template'] ?? null),
            'list_snippets' => $this->listSnippets($arguments['snippetType'] ?? null, $locale),
            'create_snippet' => $this->createSnippetAction($arguments, $locale),
            'update_snippet' => $this->updateSnippetAction($arguments, $locale),
            'set_default_snippet', 'assign_snippet_area' => $this->setDefaultSnippetAction($arguments),
            'list_snippet_areas' => $this->jsonResult($this->snippetService->listSnippetAreas($locale)),
            'get_snippet_schema' => $this->getSnippetSchemaAction($arguments),
            'publish_snippet' => $this->publishSnippetAction($arguments, $locale),
            'delete_snippet' => $this->deleteSnippetAction($arguments, $locale),
            'list_media' => $this->listMedia($arguments, $locale),
            'upload_media' => $this->uploadMedia($arguments, $locale),
            'update_media' => $this->updateMedia($arguments, $locale),
            'list_collections' => $this->listCollections($locale),
            'clear_cache' => $this->clearCache(),
            'route_health' => $this->routeHealthAction($arguments, $locale),
            'list_history_routes' => $this->listHistoryRoutesAction($arguments, $locale),
            'check_url' => $this->checkUrlAction($arguments),
            'update_resource_locator' => $this->updateResourceLocatorAction($arguments, $locale),
            'move_page' => $this->movePageAction($arguments, $locale),
            'list_redirects' => $this->listRedirectsAction($arguments),
            'create_redirect' => $this->createRedirectAction($arguments),
            'update_redirect' => $this->updateRedirectAction($arguments),
            'delete_redirect' => $this->deleteRedirectAction($arguments),
            default => new TextToolResult("Unknown action: $action"),
        };
    }

    private function listPages(string $pathPrefix, string $locale): ToolResultInterface
    {
        $pages = $this->pageService->listPages($locale, $pathPrefix);

        return new TextToolResult(json_encode($pages, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '[]');
    }

    private function getPage(string $path, string $locale): ToolResultInterface
    {
        if (empty($path)) {
            return new TextToolResult('Error: path is required');
        }

        $page = $this->pageService->getPage($path, $locale);

        if ($page === null) {
            return new TextToolResult('Page not found');
        }

        return new TextToolResult(json_encode($page, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
    }

    private function getPageStructure(string $path, string $locale): ToolResultInterface
    {
        if (empty($path)) {
            return new TextToolResult('Error: path is required');
        }

        $structure = $this->pageService->getPageStructure($path, $locale);
        if ($structure === null) {
            return new TextToolResult('Page not found');
        }

        return new TextToolResult(json_encode($structure, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function getBlock(array $arguments, string $locale): ToolResultInterface
    {
        $path = $arguments['path'] ?? '';
        if (empty($path)) {
            return new TextToolResult('Error: path is required');
        }

        $position = (int) ($arguments['position'] ?? -1);
        if ($position < 0) {
            return new TextToolResult('Error: position is required');
        }

        $page = $this->pageService->getPage($path, $locale);
        if ($page === null) {
            return new TextToolResult('Page not found');
        }

        $blocks = $page['blocks'];
        if ($position >= count($blocks)) {
            return new TextToolResult("Error: Block position {$position} out of range (0-" . (count($blocks) - 1) . ")");
        }

        return new TextToolResult(json_encode([
            'success' => true,
            'block' => $blocks[$position],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function createPage(array $arguments, string $locale): ToolResultInterface
    {
        $data = [
            'parentPath' => $arguments['parentPath'] ?? '',
            'title' => $arguments['title'] ?? '',
            'resourceSegment' => $arguments['resourceSegment'] ?? '',
            'seoTitle' => $arguments['seoTitle'] ?? null,
            'seoDescription' => $arguments['seoDescription'] ?? null,
            'seoKeywords' => $arguments['seoKeywords'] ?? null,
            'publish' => ($arguments['publish'] ?? 'false') === 'true' || ($arguments['publish'] ?? false) === true,
            'excerptTitle' => $arguments['excerptTitle'] ?? null,
            'excerptDescription' => $arguments['excerptDescription'] ?? null,
            'excerptImage' => isset($arguments['excerptImage']) ? (int) $arguments['excerptImage'] : null,
        ];

        // Optional - omitting it keeps the previous tailwind-only behaviour.
        if (!empty($arguments['template'])) {
            $data['template'] = (string) $arguments['template'];
        }

        $result = $this->pageService->createPage($data, $locale);

        return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
    }

    /**
     * Copy a page with all blocks to a new location.
     *
     * @param array<string, mixed> $arguments
     */
    private function copyPageAction(array $arguments, string $locale): ToolResultInterface
    {
        $data = [
            'sourcePath' => $arguments['sourcePath'] ?? $arguments['path'] ?? '',
            'parentPath' => $arguments['parentPath'] ?? null,
            // Omitted: copyPage() inherits the source page's template.
            'template' => !empty($arguments['template']) ? (string) $arguments['template'] : null,
            'title' => $arguments['title'] ?? '',
            'resourceSegment' => $arguments['resourceSegment'] ?? '',
            'seoTitle' => $arguments['seoTitle'] ?? null,
            'seoDescription' => $arguments['seoDescription'] ?? null,
            'excerptTitle' => $arguments['excerptTitle'] ?? null,
            'excerptDescription' => $arguments['excerptDescription'] ?? null,
            'excerptImage' => isset($arguments['excerptImage']) ? (int) $arguments['excerptImage'] : null,
            'publish' => ($arguments['publish'] ?? 'false') === 'true' || ($arguments['publish'] ?? false) === true,
        ];

        $result = $this->pageService->copyPage($data, $locale);

        return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function updatePageTitleAction(array $arguments, string $locale): ToolResultInterface
    {
        $path = $arguments['path'] ?? '';
        $title = $arguments['title'] ?? '';

        if (empty($path)) {
            return new TextToolResult('Error: path is required');
        }

        if (empty($title)) {
            return new TextToolResult('Error: title is required');
        }

        $result = $this->pageService->updatePageTitle($path, $title, $locale);
        $result = $this->applyPublishFlag($result, $arguments, $locale);

        return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
    }

    /**
     * Update excerpt data on an existing page.
     *
     * @param array<string, mixed> $arguments
     */
    private function updateExcerptAction(array $arguments, string $locale): ToolResultInterface
    {
        $path = $arguments['path'] ?? '';
        if (empty($path)) {
            return new TextToolResult('Error: path is required');
        }

        $data = [];
        if (array_key_exists('excerptTitle', $arguments)) {
            $data['excerptTitle'] = $arguments['excerptTitle'];
        }

        if (array_key_exists('excerptDescription', $arguments)) {
            $data['excerptDescription'] = $arguments['excerptDescription'];
        }

        if (array_key_exists('excerptImage', $arguments)) {
            $data['excerptImage'] = $arguments['excerptImage'] !== null ? (int) $arguments['excerptImage'] : null;
        }

        if (empty($data)) {
            return new TextToolResult('Error: at least one of excerptTitle, excerptDescription, excerptImage is required');
        }

        $result = $this->pageService->updateExcerpt($path, $data, $locale);
        $result = $this->applyPublishFlag($result, $arguments, $locale);

        return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
    }

    /**
     * Change the template of an existing page.
     *
     * @param array<string, mixed> $arguments
     */
    private function switchTemplateAction(array $arguments, string $locale): ToolResultInterface
    {
        $path = $arguments['path'] ?? '';
        if (empty($path)) {
            return new TextToolResult('Error: path is required');
        }

        $template = $arguments['template'] ?? '';
        if (empty($template)) {
            return new TextToolResult(
                'Error: template is required. Supported: '
                . implode(', ', PageService::SWITCHABLE_TEMPLATES)
            );
        }

        $result = $this->pageService->switchTemplate($path, (string) $template, $locale);
        $result = $this->applyPublishFlag($result, $arguments, $locale);

        return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
    }

    /**
     * Update the base data of a training-detail page: the fields that live outside the
     * `blocks` collection.
     *
     * @param array<string, mixed> $arguments
     */
    private function updateTrainingDataAction(array $arguments, string $locale): ToolResultInterface
    {
        $path = $arguments['path'] ?? '';
        if (empty($path)) {
            return new TextToolResult('Error: path is required');
        }

        $data = [];

        foreach (['paymenturl', 'date'] as $field) {
            if (array_key_exists($field, $arguments)) {
                $value = $arguments[$field];
                $data[$field] = $value === null ? null : $this->unescapeUnicode((string) $value);
            }
        }

        // trainerItems: JSON array of contact refs, e.g. ["c1","c38"]. Bare ids are accepted
        // and prefixed, since the admin stores contacts as c<id>.
        if (array_key_exists('trainerItems', $arguments)) {
            $decoded = $this->decodeJsonArgument($arguments['trainerItems'], 'trainerItems');
            if ($decoded instanceof ToolResultInterface) {
                return $decoded;
            }

            $data['trainerItems'] = array_map(
                static fn ($ref) => is_numeric($ref) ? 'c' . $ref : (string) $ref,
                $decoded,
            );
        }

        // factItems: JSON array of {headline, description}
        if (array_key_exists('factItems', $arguments)) {
            $decoded = $this->decodeJsonArgument($arguments['factItems'], 'factItems');
            if ($decoded instanceof ToolResultInterface) {
                return $decoded;
            }

            $data['factItems'] = $decoded;
        }

        if (empty($data)) {
            return new TextToolResult(
                'Error: at least one of paymenturl, date, trainerItems, factItems is required'
            );
        }

        $result = $this->pageService->updateTrainingData($path, $data, $locale);
        $result = $this->applyPublishFlag($result, $arguments, $locale);

        return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
    }

    /**
     * Decode a JSON array argument, returning an error result instead on bad input.
     *
     * @return array<mixed>|ToolResultInterface
     */
    private function decodeJsonArgument(mixed $raw, string $name): array|ToolResultInterface
    {
        if (is_array($raw)) {
            return $raw;
        }

        $decoded = json_decode((string) $raw, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            return new TextToolResult(
                "Error: {$name} must be a valid JSON array. "
                . 'JSON error: ' . json_last_error_msg()
                . '. First 200 chars: ' . mb_substr((string) $raw, 0, 200)
            );
        }

        return $decoded;
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function updateSeoAction(array $arguments, string $locale): ToolResultInterface
    {
        $path = $arguments['path'] ?? '';
        if (empty($path)) {
            return new TextToolResult('Error: path is required');
        }

        $data = [];
        if (array_key_exists('seoTitle', $arguments)) {
            $data['seoTitle'] = $arguments['seoTitle'];
        }

        if (array_key_exists('seoDescription', $arguments)) {
            $data['seoDescription'] = $arguments['seoDescription'];
        }

        if (array_key_exists('seoKeywords', $arguments)) {
            $data['seoKeywords'] = $arguments['seoKeywords'];
        }

        if (empty($data)) {
            return new TextToolResult('Error: at least one of seoTitle, seoDescription, seoKeywords is required');
        }

        $result = $this->pageService->updateSeo($path, $data, $locale);
        $result = $this->applyPublishFlag($result, $arguments, $locale);

        return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
    }

    /**
     * Content writes update the DRAFT workspace only. Honour the publish flag
     * on write actions: without it, annotate the result with a nextAction
     * hint; with publish="true", run the real Sulu publish (app:page:publish
     * via DocumentManager in a fresh process), which copies the draft to the
     * live workspace, sets i18n:<locale>-published and refreshes the routes.
     *
     * @param array<string, mixed> $writeResult
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function applyPublishFlag(array $writeResult, array $arguments, string $locale): array
    {
        if (empty($writeResult['success'])) {
            return $writeResult;
        }

        $path = (string) ($arguments['path'] ?? '');

        if (($arguments['publish'] ?? 'false') !== 'true') {
            $writeResult['published'] = false;
            $writeResult['nextAction'] = 'draft saved only - pass publish:"true" on this action or call action=publish to make it live';

            return $writeResult;
        }

        $publishResult = $this->pageService->publishPage($path, $locale);
        $writeResult['published'] = (bool) ($publishResult['success'] ?? false);
        $writeResult['liveUrl'] = $publishResult['liveUrl'] ?? null;
        $writeResult['routeHealth'] = $publishResult['routeHealth'] ?? null;

        if (empty($publishResult['success'])) {
            $writeResult['message'] = ($writeResult['message'] ?? 'Write succeeded')
                . ' - but publish failed: ' . ($publishResult['message'] ?? 'unknown error');
            $writeResult['nextAction'] = $publishResult['nextAction']
                ?? 'run route_health for this path, then bin/console nca:routes:repair --dry-run.';
        }

        return $writeResult;
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function addBlock(array $arguments, string $locale): ToolResultInterface
    {
        $path = $arguments['path'] ?? '';
        $blockType = $arguments['blockType'] ?? 'headline-paragraphs';
        $headline = $this->unescapeUnicode($arguments['headline'] ?? '');
        $position = (int) ($arguments['position'] ?? 0);

        if (empty($path)) {
            return new TextToolResult('Error: path is required');
        }

        // Handle subpages-overview: build smart_content JSON config
        if ($blockType === 'subpages-overview') {
            $dataSource = $arguments['dataSource'] ?? null;
            if (empty($dataSource)) {
                // Auto-detect: use parent page UUID as dataSource
                $parentPath = dirname($path);
                $parentUuid = $this->pageService->getPageUuid($parentPath);
                if ($parentUuid === null) {
                    return new TextToolResult('Error: subpages-overview block requires dataSource parameter (UUID of source page). Auto-detection failed: parent page not found at ' . $parentPath);
                }

                $dataSource = $parentUuid;
            }

            $includeSubFolders = ($arguments['includeSubFolders'] ?? 'true') !== 'false';

            $smartContentConfig = json_encode([
                'audienceTargeting' => null,
                'categories' => null,
                'categoryOperator' => null,
                'dataSource' => $dataSource,
                'includeSubFolders' => $includeSubFolders,
                'limitResult' => null,
                'sortBy' => null,
                'sortMethod' => null,
                'tagOperator' => null,
                'tags' => null,
                'types' => null,
                'presentAs' => null,
            ]) ?: '{}';

            $block = [
                'type' => 'subpages-overview',
                'items' => $smartContentConfig,
            ];

            if (($arguments['disableLoading'] ?? null) !== null) {
                $block['disableLoading'] = filter_var($arguments['disableLoading'], FILTER_VALIDATE_BOOLEAN);
            }

            $result = $this->pageService->addBlock($path, $block, $position, $locale);
            $result = $this->applyPublishFlag($result, $arguments, $locale);

            return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT) ?: '{}');
        }

        // Schema family of the page — required so edugate-only types (date,
        // team, quote, ...) resolve their schema instead of silently getting
        // no fields at all.
        $family = $this->pageService->getPageFamily($path, $locale);

        // Only include fields the caller actually passed — the service rejects
        // unpersisted fields, so auto-injected empty keys would fail the write.
        $hasHeadline = $headline !== '';

        // Check if items parameter is provided (for structured blocks)
        if (isset($arguments['items'])) {
            $items = json_decode($arguments['items'], true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return new TextToolResult('Error: items must be valid JSON array. JSON error: ' . json_last_error_msg() . '. First 200 chars: ' . mb_substr($arguments['items'], 0, 200));
            }

            // Normalize items: content -> description for Sulu storage (except for code items)
            $normalizedItems = array_map(function ($item) {
                // Don't normalize code items - they use 'code' not 'description'
                $itemType = $item['type'] ?? '';
                if ($itemType === 'code') {
                    return $item;
                }

                if (isset($item['content']) && !isset($item['description'])) {
                    $item['description'] = $item['content'];
                    unset($item['content']);
                }

                return $item;
            }, $items);

            // Nested property name comes from the registry, scoped to the page template's
            // schema family (faq => faqs, table => rows, edugate list => items, ...).
            $nestedKey = $this->blockTypeRegistry->getNestedName($blockType, $family) ?? 'items';

            $block = ['type' => $blockType];
            if ($hasHeadline) {
                $block['headline'] = $headline;
            }

            $block[$nestedKey] = $this->normalizeNestedMediaItems($normalizedItems);

            // Also merge flat properties from content parameter if provided
            $content = $arguments['content'] ?? '';
            if (!empty($content)) {
                $decoded = json_decode($content, true);
                if (is_array($decoded) && !isset($decoded[0])) {
                    foreach ($decoded as $key => $value) {
                        $block[$key] ??= $value;
                    }
                }
            }
        } else {
            // Fallback: use simple content parameter or JSON object with flat properties
            $content = $arguments['content'] ?? '';

            // Check if content is a JSON object with flat properties (like card-trio)
            if (!empty($content)) {
                $decoded = json_decode($content, true);
                // If it's an associative array (object), spread properties onto block
                if (is_array($decoded) && !isset($decoded[0])) {
                    $block = ['type' => $blockType];
                    if ($hasHeadline) {
                        $block['headline'] = $headline;
                    }

                    foreach ($decoded as $key => $value) {
                        $block[$key] = $value;
                    }
                } else {
                    // Regular string content or indexed array - use buildBlock
                    $block = $this->buildBlock($blockType, $headline, $content);
                }
            } else {
                $block = $this->buildBlock($blockType, $headline, $content);
            }
        }

        // Handle snippets parameter for contact block
        if (isset($arguments['snippets'])) {
            $snippets = json_decode($arguments['snippets'], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($snippets)) {
                $block['snippets'] = $snippets;
            }
        }

        // Handle CTA-button fields
        if (isset($arguments['text'])) {
            $block['text'] = $this->unescapeUnicode($arguments['text']);
        }

        if (isset($arguments['url'])) {
            $block['url'] = $arguments['url'];
        }

        if (isset($arguments['texttwo'])) {
            $block['texttwo'] = $this->unescapeUnicode($arguments['texttwo']);
        }

        if (isset($arguments['urltwo'])) {
            $block['urltwo'] = $arguments['urltwo'];
        }

        // Pass all schema-defined properties for the block type
        $schema = $this->blockTypeRegistry->getSchema($blockType, $family);
        if ($schema !== null) {
            foreach ($schema['properties'] as $propName) {
                if (isset($arguments[$propName]) && !isset($block[$propName])) {
                    $value = $arguments[$propName];
                    // Decode JSON strings for nested arrays (e.g., card1Tags)
                    if (is_string($value) && str_starts_with($value, '[')) {
                        $decoded = json_decode($value, true);
                        if (json_last_error() === JSON_ERROR_NONE) {
                            $value = $decoded;
                        }
                    }

                    $block[$propName] = is_string($value) ? $this->unescapeUnicode($value) : $value;
                }
            }
        }

        // Override quote author from explicit argument (takes priority over headline mapping)
        if ($blockType === 'quote' && isset($arguments['author'])) {
            $block['author'] = $this->unescapeUnicode($arguments['author']);
        }

        // Normalize media fields to {"ids": [...]} format for BlockWriter
        foreach (['image', 'images'] as $mediaField) {
            if (isset($block[$mediaField])) {
                $block[$mediaField] = $this->normalizeMediaValue($block[$mediaField]);
            }
        }

        if ($blockType === 'workshop-offer') {
            $offerError = $this->validateWorkshopOffer($block['offer'] ?? null, $locale);
            if ($offerError !== null) {
                return new TextToolResult($offerError);
            }
        }

        $result = $this->pageService->addBlock($path, $block, $position, $locale);
        $result = $this->applyPublishFlag($result, $arguments, $locale);

        return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT) ?: '{}');
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function removeBlock(array $arguments, string $locale): ToolResultInterface
    {
        $path = $arguments['path'] ?? '';
        $position = (int) ($arguments['position'] ?? 0);

        if (empty($path)) {
            return new TextToolResult('Error: path is required');
        }

        $result = $this->pageService->removeBlock($path, $position, $locale);
        $result = $this->applyPublishFlag($result, $arguments, $locale);

        return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT) ?: '{}');
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function removeBlocksBatch(array $arguments, string $locale): ToolResultInterface
    {
        $path = $arguments['path'] ?? '';
        if (empty($path)) {
            return new TextToolResult('Error: path is required');
        }

        $positionsRaw = $arguments['positions'] ?? '[]';
        $positions = json_decode($positionsRaw, true);
        if (!is_array($positions) || empty($positions)) {
            return new TextToolResult('Error: positions must be a non-empty JSON array of integers');
        }

        $positions = array_map(intval(...), $positions);
        $result = $this->pageService->removeBlocks($path, $positions, $locale);
        $result = $this->applyPublishFlag($result, $arguments, $locale);

        return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT) ?: '{}');
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function updateBlocksBatch(array $arguments, string $locale): ToolResultInterface
    {
        $path = $arguments['path'] ?? '';
        if (empty($path)) {
            return new TextToolResult('Error: path is required');
        }

        $updatesRaw = $arguments['updates'] ?? '[]';
        $updates = json_decode($updatesRaw, true);
        if (!is_array($updates) || empty($updates)) {
            return new TextToolResult('Error: updates must be a non-empty JSON array');
        }

        if (count($updates) > 10) {
            return new TextToolResult('Error: maximum 10 updates per call');
        }

        // Validate snippet references up front so a bad offer fails the whole batch without changes
        foreach ($updates as $update) {
            if (is_array($update) && array_key_exists('offer', $update)) {
                $offerError = $this->validateWorkshopOffer($update['offer'], $locale);
                if ($offerError !== null) {
                    return new TextToolResult('Error at position ' . ($update['position'] ?? '?') . ': ' . substr($offerError, strlen('Error: ')));
                }
            }
        }

        $updatedPositions = [];
        foreach ($updates as $update) {
            $position = (int) ($update['position'] ?? -1);
            if ($position < 0) {
                return new TextToolResult(json_encode([
                    'success' => false,
                    'message' => 'Each update must have a valid position',
                ], JSON_PRETTY_PRINT) ?: '{}');
            }

            // Pass every declared field through — the service normalizes aliases
            // (content, items[].description) and rejects unpersisted fields
            // loudly, so nothing may be dropped here.
            $blockData = [];
            foreach ($update as $key => $value) {
                if ($key === 'position') {
                    continue;
                }

                // Normalize item arrays: content -> description (except code items)
                if (is_array($value)) {
                    $value = array_map(function ($item) {
                        if (!is_array($item) || ($item['type'] ?? '') === 'code') {
                            return $item;
                        }

                        if (isset($item['content']) && !isset($item['description'])) {
                            $item['description'] = $item['content'];
                            unset($item['content']);
                        }

                        return $item;
                    }, $value);
                }

                // Media given as ID, JSON string or plain ID list becomes {"ids": [...]}, order kept.
                // {"ids": [...]} objects pass through untouched so displayOption survives.
                if (in_array($key, ['image', 'images'], true) && $this->isLooseMediaValue($value)) {
                    $value = $this->normalizeMediaValue($value);
                }

                $blockData[$key] = $value;
            }

            if (empty($blockData)) {
                return new TextToolResult(json_encode([
                    'success' => false,
                    'message' => "Update at position {$position} has no data",
                ], JSON_PRETTY_PRINT) ?: '{}');
            }

            $result = $this->pageService->updateBlock($path, $position, $blockData, $locale);
            if (!$result['success']) {
                return new TextToolResult(json_encode([
                    'success' => false,
                    'message' => "Failed at position {$position}: {$result['message']}",
                ], JSON_PRETTY_PRINT) ?: '{}');
            }

            $updatedPositions[] = $position;
        }

        // Re-read final state
        $updatedPage = $this->pageService->getPage($path, $locale);

        $response = [
            'success' => true,
            'message' => count($updates) . ' blocks updated successfully',
            'updated_positions' => $updatedPositions,
            'blocks_remaining' => $updatedPage ? count($updatedPage['blocks']) : 0,
            'blocks' => $this->pageService->formatCompactBlocks($updatedPage['blocks'] ?? []),
        ];

        $response = $this->applyPublishFlag($response, $arguments, $locale);

        return new TextToolResult(json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function routeHealthAction(array $arguments, string $locale): ToolResultInterface
    {
        $path = (string) ($arguments['path'] ?? '');
        if ($path === '') {
            return $this->jsonResult(['success' => false, 'errorCode' => 'page_not_found', 'message' => 'path is required']);
        }

        return $this->jsonResult($this->pageService->getRouteHealth($path, $locale));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function listHistoryRoutesAction(array $arguments, string $locale): ToolResultInterface
    {
        $path = (string) ($arguments['path'] ?? '');
        if ($path === '') {
            return $this->jsonResult(['success' => false, 'errorCode' => 'page_not_found', 'message' => 'path is required']);
        }

        return $this->jsonResult($this->pageService->listHistoryRoutes($path, $locale));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function checkUrlAction(array $arguments): ToolResultInterface
    {
        $url = (string) ($arguments['url'] ?? $arguments['path'] ?? '');
        if ($url === '') {
            return $this->jsonResult(['success' => false, 'errorCode' => 'invalid_url', 'message' => 'url is required (public path including locale, e.g. /de/glossare/krea-2)']);
        }

        return $this->jsonResult($this->pageService->checkUrl($url));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function updateResourceLocatorAction(array $arguments, string $locale): ToolResultInterface
    {
        $path = (string) ($arguments['path'] ?? '');
        $segment = (string) ($arguments['resourceSegment'] ?? '');
        if ($path === '') {
            return $this->jsonResult(['success' => false, 'errorCode' => 'page_not_found', 'message' => 'path is required']);
        }

        if ($segment === '') {
            return $this->jsonResult(['success' => false, 'errorCode' => 'invalid_resource_segment', 'message' => 'resourceSegment is required, e.g. /krea-2']);
        }

        return $this->jsonResult($this->pageService->updateResourceLocator(
            $path,
            $segment,
            self::isTruthyString($arguments['publish'] ?? false),
            $locale
        ));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function movePageAction(array $arguments, string $locale): ToolResultInterface
    {
        $path = (string) ($arguments['path'] ?? '');
        $target = (string) ($arguments['targetParentPath'] ?? '');
        if ($path === '') {
            return $this->jsonResult(['success' => false, 'errorCode' => 'page_not_found', 'message' => 'path is required']);
        }

        if ($target === '') {
            return $this->jsonResult(['success' => false, 'errorCode' => 'parent_not_found', 'message' => 'targetParentPath is required']);
        }

        $segment = isset($arguments['resourceSegment']) && $arguments['resourceSegment'] !== '' ? (string) $arguments['resourceSegment'] : null;

        return $this->jsonResult($this->pageService->movePage(
            $path,
            $target,
            $segment,
            self::isTruthyString($arguments['publish'] ?? false),
            $locale
        ));
    }

    private function redirects(): ?RedirectService
    {
        return $this->redirectService;
    }

    private function redirectsUnavailable(): ToolResultInterface
    {
        return $this->jsonResult(['success' => false, 'errorCode' => 'redirects_unavailable', 'message' => 'Redirect service not configured']);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function listRedirectsAction(array $arguments): ToolResultInterface
    {
        $service = $this->redirects();
        if ($service === null) {
            return $this->redirectsUnavailable();
        }

        return $this->jsonResult($service->listRedirects(
            isset($arguments['sourcePrefix']) ? (string) $arguments['sourcePrefix'] : null,
            isset($arguments['target']) ? (string) $arguments['target'] : null,
            isset($arguments['statusCode']) && $arguments['statusCode'] !== '' ? (int) $arguments['statusCode'] : null,
            isset($arguments['limit']) ? (int) $arguments['limit'] : 100,
        ));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function createRedirectAction(array $arguments): ToolResultInterface
    {
        $service = $this->redirects();
        if ($service === null) {
            return $this->redirectsUnavailable();
        }

        if (isset($arguments['redirects']) && $arguments['redirects'] !== '') {
            $items = $this->decodeJsonArgument($arguments['redirects'], 'redirects');
            if ($items instanceof ToolResultInterface) {
                return $items;
            }

            if (!array_is_list($items)) {
                $items = [$items];
            }
        } else {
            $items = [array_intersect_key($arguments, array_flip(['source', 'sourceHost', 'target', 'statusCode', 'enabled']))];
        }

        return $this->jsonResult($service->createRedirects(array_values(array_filter($items, is_array(...)))));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function updateRedirectAction(array $arguments): ToolResultInterface
    {
        $service = $this->redirects();
        if ($service === null) {
            return $this->redirectsUnavailable();
        }

        $id = (string) ($arguments['id'] ?? '');
        if ($id === '') {
            return $this->jsonResult(['success' => false, 'errorCode' => 'redirect_not_found', 'message' => 'id is required (see list_redirects)']);
        }

        return $this->jsonResult($service->updateRedirect($id, array_intersect_key($arguments, array_flip(['source', 'sourceHost', 'target', 'statusCode', 'enabled']))));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function deleteRedirectAction(array $arguments): ToolResultInterface
    {
        $service = $this->redirects();
        if ($service === null) {
            return $this->redirectsUnavailable();
        }

        $id = (string) ($arguments['id'] ?? '');
        if ($id === '') {
            return $this->jsonResult(['success' => false, 'errorCode' => 'redirect_not_found', 'message' => 'id is required (see list_redirects)']);
        }

        return $this->jsonResult($service->deleteRedirect($id, (string) ($arguments['confirm'] ?? '')));
    }

    private function publishPage(string $path, string $locale): ToolResultInterface
    {
        if (empty($path)) {
            return new TextToolResult('Error: path is required');
        }

        $result = $this->pageService->publishPage($path, $locale);

        return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT) ?: '{}');
    }

    private function unpublishPage(string $path, string $locale): ToolResultInterface
    {
        if (empty($path)) {
            return new TextToolResult('Error: path is required');
        }

        $result = $this->pageService->unpublishPage($path, $locale);

        return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT) ?: '{}');
    }

    /**
     * delete_page MCP action. Delegates the full safety pipeline to
     * PageService::deletePageSafe().
     *
     * @param array<string, mixed> $arguments
     */
    private function deletePageAction(array $arguments, string $locale): ToolResultInterface
    {
        $path = (string) ($arguments['path'] ?? '');
        if ($path === '') {
            return new TextToolResult(json_encode([
                'success' => false,
                'errorCode' => 'page_not_found',
                'message' => 'path is required',
            ], JSON_PRETTY_PRINT) ?: '{}');
        }

        $result = $this->pageService->deletePageSafe([
            'path' => $path,
            'locale' => $locale,
            'confirm' => (string) ($arguments['confirm'] ?? ''),
            'children' => (string) ($arguments['children'] ?? 'reject'),
            'expectedChildCount' => isset($arguments['expectedChildCount']) ? (int) $arguments['expectedChildCount'] : null,
            'dryRun' => self::isTruthyString($arguments['dryRun'] ?? false),
        ]);

        return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
    }

    /**
     * delete_pages MCP action. Batched all-or-nothing delete.
     *
     * @param array<string, mixed> $arguments
     */
    private function deletePagesAction(array $arguments, string $locale): ToolResultInterface
    {
        $pathsRaw = $arguments['paths'] ?? '[]';
        $paths = json_decode((string) $pathsRaw, true);
        if (!is_array($paths)) {
            return new TextToolResult(json_encode([
                'success' => false,
                'errorCode' => 'page_not_found',
                'message' => 'paths must be a JSON array of PHPCR paths',
            ], JSON_PRETTY_PRINT) ?: '{}');
        }

        $paths = array_values(array_filter($paths, fn ($p): bool => is_string($p) && trim($p) !== ''));
        $result = $this->pageService->deletePagesBatch(
            $paths,
            $locale,
            (string) ($arguments['confirm'] ?? ''),
            self::isTruthyString($arguments['dryRun'] ?? false)
        );

        return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
    }

    /**
     * list_references MCP action. Returns every incoming reference for a path.
     *
     * @param array<string, mixed> $arguments
     */
    private function listReferencesAction(array $arguments, string $locale): ToolResultInterface
    {
        $path = (string) ($arguments['path'] ?? '');
        if ($path === '') {
            return new TextToolResult(json_encode([
                'success' => false,
                'errorCode' => 'page_not_found',
                'message' => 'path is required',
            ], JSON_PRETTY_PRINT) ?: '{}');
        }

        $result = $this->pageService->listIncomingReferences($path, $locale);

        return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
    }

    /**
     * MCP transport delivers booleans as strings ("true"/"false") or actual bools.
     */
    private static function isTruthyString(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_string($value)) {
            return strtolower($value) === 'true' || $value === '1';
        }

        return (bool) $value;
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function updateBlock(array $arguments, string $locale): ToolResultInterface
    {
        $path = $arguments['path'] ?? '';
        $position = (int) ($arguments['position'] ?? 0);

        if (empty($path)) {
            return new TextToolResult('Error: path is required');
        }

        // Auto-detect blockType from existing block if not provided
        $blockType = $arguments['blockType'] ?? null;
        if ($blockType === null) {
            $page = $this->pageService->getPage($path, $locale);
            if ($page && isset($page['blocks'][$position])) {
                $blockType = $page['blocks'][$position]['type'] ?? null;
            }
        }

        // Schema family of the page — required so edugate-only types (date,
        // team, quote, ...) resolve their schema instead of silently getting
        // no fields at all.
        $family = $this->pageService->getPageFamily($path, $locale);

        $blockData = [];
        if (isset($arguments['headline'])) {
            $blockData['headline'] = $this->unescapeUnicode($arguments['headline']);
        }

        if (isset($arguments['content'])) {
            $blockData['content'] = $arguments['content'];
        }

        // Handle items parameter for complete items replacement
        if (isset($arguments['items'])) {
            $items = json_decode($arguments['items'], true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return new TextToolResult('Error: items must be valid JSON array. JSON error: ' . json_last_error_msg() . '. First 200 chars: ' . mb_substr($arguments['items'], 0, 200));
            }

            // Normalize items: content -> description for Sulu storage (except for code items)
            $normalizedItems = array_map(function ($item) {
                // Don't normalize code items - they use 'code' not 'description'
                $itemType = $item['type'] ?? '';
                if ($itemType === 'code') {
                    return $item;
                }

                if (isset($item['content']) && !isset($item['description'])) {
                    $item['description'] = $item['content'];
                    unset($item['content']);
                }

                return $item;
            }, $items);

            // Nested property name comes from the registry, scoped to the page template's
            // schema family (see addBlock()).
            $nestedKey = $this->blockTypeRegistry->getNestedName($blockType, $family) ?? 'items';
            $blockData[$nestedKey] = $this->normalizeNestedMediaItems($normalizedItems);
        }

        // Pass all schema-defined properties for the block type
        if ($blockType !== null) {
            $schema = $this->blockTypeRegistry->getSchema($blockType, $family);
            if ($schema !== null) {
                foreach ($schema['properties'] as $propName) {
                    if (isset($arguments[$propName]) && !isset($blockData[$propName])) {
                        $value = $arguments[$propName];
                        // Decode JSON strings for nested arrays (e.g., card1Tags)
                        if (is_string($value) && str_starts_with($value, '[')) {
                            $decoded = json_decode($value, true);
                            if (json_last_error() === JSON_ERROR_NONE) {
                                $value = $decoded;
                            }
                        }

                        $blockData[$propName] = $value;
                    }
                }
            }
        }

        // Override quote author from explicit argument (takes priority over headline mapping)
        if ($blockType === 'quote' && isset($arguments['author'])) {
            $blockData['author'] = $arguments['author'];
        }

        // Pick up image/images from top-level arguments if not already in blockData
        foreach (['image', 'images'] as $mediaField) {
            if (isset($arguments[$mediaField]) && !isset($blockData[$mediaField])) {
                $blockData[$mediaField] = $arguments[$mediaField];
            }
        }

        // Normalize media fields to {"ids": [...]} format for BlockWriter
        foreach (['image', 'images'] as $mediaField) {
            if (isset($blockData[$mediaField])) {
                $blockData[$mediaField] = $this->normalizeMediaValue($blockData[$mediaField]);
            }
        }

        if (empty($blockData)) {
            return new TextToolResult('Error: at least one of headline, content, items, or block-specific properties is required');
        }

        if (array_key_exists('offer', $blockData)) {
            $offerError = $this->validateWorkshopOffer($blockData['offer'] ?? null, $locale);
            if ($offerError !== null) {
                return new TextToolResult($offerError);
            }
        }

        $result = $this->pageService->updateBlock($path, $position, $blockData, $locale);
        $result = $this->applyPublishFlag($result, $arguments, $locale);

        return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT) ?: '{}');
    }

    /**
     * Append items to an existing block without replacing existing items.
     * Useful for adding FAQ entries, table rows, etc. incrementally.
     *
     * @param array<string, mixed> $arguments
     */
    private function appendToBlock(array $arguments, string $locale): ToolResultInterface
    {
        $path = $arguments['path'] ?? '';
        $position = (int) ($arguments['position'] ?? 0);

        if (empty($path)) {
            return new TextToolResult('Error: path is required');
        }

        if (!isset($arguments['items'])) {
            return new TextToolResult('Error: items is required for append_to_block action');
        }

        $items = json_decode($arguments['items'], true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return new TextToolResult('Error: items must be valid JSON array. JSON error: ' . json_last_error_msg() . '. First 200 chars: ' . mb_substr($arguments['items'], 0, 200));
        }

        // Normalize items: content -> description for Sulu storage (except for code items)
        $normalizedItems = array_map(function ($item) {
            // Don't normalize code items - they use 'code' not 'description'
            $itemType = $item['type'] ?? '';
            if ($itemType === 'code') {
                return $item;
            }

            if (isset($item['content']) && !isset($item['description'])) {
                $item['description'] = $item['content'];
                unset($item['content']);
            }

            return $item;
        }, $items);

        $result = $this->pageService->appendToBlock($path, $position, $normalizedItems, $locale);
        $result = $this->applyPublishFlag($result, $arguments, $locale);

        return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT) ?: '{}');
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function moveBlock(array $arguments, string $locale): ToolResultInterface
    {
        $path = $arguments['path'] ?? '';
        $fromPosition = (int) ($arguments['from_position'] ?? -1);
        $toPosition = (int) ($arguments['to_position'] ?? -1);

        if (empty($path)) {
            return new TextToolResult('Error: path is required');
        }

        if ($fromPosition < 0) {
            return new TextToolResult('Error: from_position is required');
        }

        if ($toPosition < 0) {
            return new TextToolResult('Error: to_position is required');
        }

        $result = $this->pageService->moveBlock($path, $fromPosition, $toPosition, $locale);
        $result = $this->applyPublishFlag($result, $arguments, $locale);

        return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT) ?: '{}');
    }

    /**
     * List all block types with full schema information from BlockTypeRegistry.
     */
    private function listBlockTypes(?string $template = null): ToolResultInterface
    {
        $family = BlockTypeRegistry::familyFor($template);

        $types = [];
        foreach ($this->blockTypeRegistry->getAllTypes($family) as $name) {
            $schema = $this->blockTypeRegistry->getSchema($name, $family);
            $types[] = [
                'name' => $name,
                'properties' => $schema['properties'] ?? [],
                'nested' => $this->blockTypeRegistry->getNestedName($name, $family),
                'nestedType' => $this->blockTypeRegistry->getNestedType($name, $family),
                'nestedProperties' => $this->blockTypeRegistry->getNestedProperties($name, $family),
                'description' => $this->blockTypeRegistry->getDescription($name, $family),
                'example' => $this->blockTypeRegistry->getExample($name, $family),
            ];
        }

        return new TextToolResult(json_encode([
            'template' => $template ?? 'tailwind',
            'family' => $family,
            'types' => $types,
            'total' => count($types),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
    }

    /**
     * Get detailed schema for a specific block type.
     */
    private function getBlockSchema(string $blockType, ?string $template = null): ToolResultInterface
    {
        $family = BlockTypeRegistry::familyFor($template);

        if (empty($blockType)) {
            return new TextToolResult(json_encode([
                'error' => 'blockTypeName is required',
                'available_types' => $this->blockTypeRegistry->getAllTypes($family),
            ], JSON_PRETTY_PRINT));
        }

        if (!$this->blockTypeRegistry->hasType($blockType, $family)) {
            // Distinguish "no such block type anywhere" from "exists, but belongs to the
            // other template's block library" - the latter is the actionable mistake.
            $error = $this->blockTypeRegistry->getSchemaForRead($blockType, $family) !== null
                ? "Block type '{$blockType}' not found for template '"
                    . ($template ?? 'tailwind') . "': it belongs to a different template's block set"
                : "Block type '{$blockType}' not found";

            return new TextToolResult(json_encode([
                'error' => $error,
                'available_types' => $this->blockTypeRegistry->getAllTypes($family),
            ], JSON_PRETTY_PRINT));
        }

        $schema = $this->blockTypeRegistry->getSchema($blockType, $family);
        return new TextToolResult(json_encode([
            'name' => $blockType,
            'family' => $family,
            'properties' => $schema['properties'] ?? [],
            'nested' => $this->blockTypeRegistry->getNestedName($blockType, $family),
            'nestedType' => $this->blockTypeRegistry->getNestedType($blockType, $family),
            'nestedProperties' => $this->blockTypeRegistry->getNestedProperties($blockType, $family),
            'description' => $this->blockTypeRegistry->getDescription($blockType, $family),
            'example' => $this->blockTypeRegistry->getExample($blockType, $family),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /**
     * List snippets using SnippetService.
     */
    private function listSnippets(?string $snippetType, string $locale): ToolResultInterface
    {
        $result = $this->snippetService->listSnippets($snippetType, $locale);

        return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function createSnippetAction(array $arguments, string $locale): ToolResultInterface
    {
        $snippetType = trim((string) ($arguments['snippetType'] ?? ''));
        $title = trim((string) ($arguments['title'] ?? ''));

        if ($snippetType === '' || $title === '') {
            return new TextToolResult('Error: snippetType and title are required. Call get_snippet_schema first to see the fields.');
        }

        $data = $this->decodeSnippetData($arguments);
        if ($data === null) {
            return new TextToolResult('Error: data must be a JSON object, e.g. {"eyebrow":"Workshop","steps":[]}. Call get_snippet_schema snippetType=' . $snippetType . ' for the fields.');
        }

        $publish = $this->isTrue($arguments['publish'] ?? true);

        $result = $this->snippetService->createSnippet($snippetType, $title, $data, $locale, $publish);
        if ($result['success'] && $publish) {
            $result['cacheCleared'] = $this->pageService->invalidateCacheTags([(string) ($result['uuid'] ?? '')]);
        }

        return $this->jsonResult($result);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function updateSnippetAction(array $arguments, string $locale): ToolResultInterface
    {
        $uuid = trim((string) ($arguments['uuid'] ?? ''));

        if ($uuid === '') {
            return new TextToolResult('Error: uuid (or snippet path) is required');
        }

        $data = $this->decodeSnippetData($arguments);
        if ($data === null || $data === []) {
            return new TextToolResult('Error: data must be a non-empty JSON object, e.g. {"headline":"Neu"}');
        }

        $publish = $this->isTrue($arguments['publish'] ?? true);

        $result = $this->snippetService->updateSnippet($uuid, $data, $locale, $publish);
        if ($result['success'] && $publish) {
            $result['cacheCleared'] = $this->pageService->invalidateCacheTags([(string) ($result['uuid'] ?? $uuid)]);
        }

        return $this->jsonResult($result);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function publishSnippetAction(array $arguments, string $locale): ToolResultInterface
    {
        $uuid = trim((string) ($arguments['uuid'] ?? ''));
        if ($uuid === '') {
            return new TextToolResult('Error: uuid (or snippet path) is required');
        }

        $result = $this->snippetService->publishSnippet($uuid, $locale);
        if ($result['success']) {
            $result['cacheCleared'] = $this->pageService->invalidateCacheTags([(string) ($result['uuid'] ?? $uuid)]);
        }

        return $this->jsonResult($result);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function getSnippetSchemaAction(array $arguments): ToolResultInterface
    {
        $snippetType = trim((string) ($arguments['snippetType'] ?? ''));
        if ($snippetType === '') {
            return new TextToolResult('Error: snippetType is required, e.g. workshop_offer');
        }

        return $this->jsonResult($this->snippetService->getSnippetSchema($snippetType));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function setDefaultSnippetAction(array $arguments): ToolResultInterface
    {
        $area = trim((string) ($arguments['area'] ?? ''));
        if ($area === '') {
            return new TextToolResult('Error: area is required. Use list_snippet_areas to see available areas.');
        }

        if (!array_key_exists('uuid', $arguments)) {
            return new TextToolResult('Error: uuid is required (snippet uuid, or null to clear the area)');
        }

        $uuid = $arguments['uuid'];
        $uuid = $uuid === null || in_array(trim((string) $uuid), ['', 'null'], true) ? null : trim((string) $uuid);

        $result = $this->snippetService->setDefaultSnippet($area, $uuid);
        if ($result['success']) {
            $result['cacheCleared'] = $this->pageService->invalidateCacheTags(array_filter([$uuid, 'snippet_area-' . $area]));
        }

        return $this->jsonResult($result);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function deleteSnippetAction(array $arguments, string $locale): ToolResultInterface
    {
        $uuid = trim((string) ($arguments['uuid'] ?? ''));
        if ($uuid === '') {
            return new TextToolResult('Error: uuid is required');
        }

        $dryRun = $this->isTrue($arguments['dryRun'] ?? false);
        $result = $this->snippetService->deleteSnippet($uuid, (string) ($arguments['confirm'] ?? ''), $dryRun, $locale);

        if (($result['success'] ?? false) && !$dryRun) {
            $result['cacheCleared'] = $this->pageService->invalidateCacheTags([$uuid]);
        }

        return $this->jsonResult($result);
    }

    /**
     * Check that an offer value references an existing workshop_offer snippet.
     *
     * @return string|null error message, null when valid
     */
    private function validateWorkshopOffer(mixed $offer, string $locale): ?string
    {
        if (!is_string($offer) || trim($offer) === '') {
            return 'Error: workshop-offer requires offer (UUID of a workshop_offer snippet). Use list_snippets snippetType=workshop_offer.';
        }

        $snippet = $this->snippetService->getSnippet(trim($offer), $locale);
        if ($snippet === null) {
            return "Error: offer snippet not found: {$offer}. Use list_snippets snippetType=workshop_offer.";
        }

        if ($snippet['template'] !== 'workshop_offer') {
            return "Error: offer must reference a workshop_offer snippet, got '{$snippet['template']}' ({$snippet['title']}). Nothing was changed.";
        }

        return null;
    }

    private function isTrue(mixed $value): bool
    {
        return $value === true || $value === 'true' || $value === '1' || $value === 1;
    }

    /**
     * @param array<string, mixed> $result
     */
    private function jsonResult(array $result): ToolResultInterface
    {
        return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>|null
     */
    private function decodeSnippetData(array $arguments): ?array
    {
        if (!isset($arguments['data']) || !is_string($arguments['data'])) {
            return null;
        }

        $decoded = json_decode($arguments['data'], true);

        if (!is_array($decoded)) {
            return null;
        }

        return $decoded;
    }

    /**
     * List media using MediaService.
     *
     * @param array<string, mixed> $arguments
     */
    private function listMedia(array $arguments, string $locale): ToolResultInterface
    {
        $search = $arguments['search'] ?? null;
        $collectionId = isset($arguments['collectionId']) ? (int) $arguments['collectionId'] : null;
        $limit = (int) ($arguments['limit'] ?? 50);
        $offset = (int) ($arguments['offset'] ?? 0);

        $result = $this->mediaService->listMedia($search, $collectionId, $locale, $limit, $offset);

        return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
    }

    /**
     * Upload media to Sulu's media library from URL or local file path.
     *
     * @param array<string, mixed> $arguments
     */
    private function uploadMedia(array $arguments, string $locale): ToolResultInterface
    {
        $title = $this->unescapeUnicode($arguments['title'] ?? '');
        $sourceUrl = $arguments['sourceUrl'] ?? null;
        $filePath = $arguments['filePath'] ?? null;
        $collectionId = isset($arguments['collectionId']) ? (int) $arguments['collectionId'] : 1;
        $filename = !empty($arguments['filename']) ? $arguments['filename'] : null;

        if (empty($title)) {
            return new TextToolResult('Error: title is required for upload_media');
        }

        if (empty($sourceUrl) && empty($filePath)) {
            return new TextToolResult('Error: either sourceUrl or filePath is required for upload_media');
        }

        try {
            if (!empty($sourceUrl)) {
                $result = $this->mediaService->uploadMediaFromUrl($sourceUrl, $title, $collectionId, $locale, $filename);
            } else {
                $result = $this->mediaService->uploadMediaFromPath($filePath, $title, $collectionId, $locale, $filename);
            }

            return new TextToolResult(json_encode([
                'success' => true,
                'message' => "Media uploaded successfully with ID {$result['id']}",
                'id' => $result['id'],
                'title' => $result['title'],
                'filename' => $result['filename'],
                'mimeType' => $result['mimeType'],
                'size' => $result['size'],
                'collectionId' => $result['collectionId'],
                'usage_hint' => "Use media ID {$result['id']} in add_block image/images parameter or excerptImage",
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
        } catch (RuntimeException $e) {
            return new TextToolResult(json_encode([
                'success' => false,
                'error' => $e->getMessage(),
            ], JSON_PRETTY_PRINT) ?: '{}');
        } catch (Exception $e) {
            return new TextToolResult(json_encode([
                'success' => false,
                'error' => 'Upload failed: ' . $e->getMessage(),
            ], JSON_PRETTY_PRINT) ?: '{}');
        }
    }

    /**
     * Update the title of an existing media item.
     *
     * @param array<string, mixed> $arguments
     */
    private function updateMedia(array $arguments, string $locale): ToolResultInterface
    {
        $mediaId = isset($arguments['mediaId']) ? (int) $arguments['mediaId'] : null;
        $title = $this->unescapeUnicode($arguments['title'] ?? '');

        if ($mediaId === null || $mediaId < 1) {
            return new TextToolResult('Error: mediaId is required for update_media action');
        }

        if (empty($title)) {
            return new TextToolResult('Error: title is required for update_media action');
        }

        $result = $this->mediaService->updateMediaTitle($mediaId, $title, $locale);

        return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
    }

    /**
     * List all media collections.
     */
    private function listCollections(string $locale): ToolResultInterface
    {
        $collections = $this->mediaService->listCollections($locale);

        return new TextToolResult(json_encode([
            'collections' => $collections,
            'total' => count($collections),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
    }

    /**
     * Clear all Symfony/Sulu caches.
     */
    private function clearCache(): ToolResultInterface
    {
        $result = $this->pageService->clearCache();

        return new TextToolResult(json_encode($result, JSON_PRETTY_PRINT) ?: '{}');
    }

    /**
     * Normalize media fields inside nested block items (e.g. hockenheim story
     * chapters: image/image2) to {"ids": [...]} so the BlockWriter json
     * encoding matches what MediaSelectionContentType::read() expects.
     *
     * @param array<int, array<string, mixed>> $items
     *
     * @return array<int, array<string, mixed>>
     */
    private function normalizeNestedMediaItems(array $items): array
    {
        $mediaFields = ['image', 'images', 'image2'];

        return array_map(function (array $item) use ($mediaFields) {
            foreach ($mediaFields as $field) {
                if (isset($item[$field])) {
                    $item[$field] = $this->normalizeMediaValue($item[$field]);
                }
            }

            return $item;
        }, $items);
    }

    /**
     * True for media values that still need normalizing: a media ID, a JSON/numeric
     * string or a plain list of IDs. Objects and lists of objects are left alone.
     */
    private function isLooseMediaValue(mixed $value): bool
    {
        if (is_int($value) || is_string($value)) {
            return true;
        }

        return is_array($value) && $value !== [] && array_is_list($value)
            && array_filter($value, is_array(...)) === [];
    }

    /**
     * Normalize media values from MCP input to BlockWriter-compatible format.
     *
     * Accepts various formats and converts to {"ids": [int, ...]}:
     * - "42" or 42 → {"ids": [42]}
     * - "[100, 101]" or [100, 101] → {"ids": [100, 101]}
     * - {"id": 42} or '{"id":42}' → {"ids": [42]}
     * - {"ids": [42]} → returned as-is
     *
     * @param mixed $value Raw media value from MCP arguments
     * @return array{ids: list<int>} Normalized format for BlockWriter
     */
    private function normalizeMediaValue(mixed $value): array
    {
        // Already in correct format
        if (is_array($value) && isset($value['ids'])) {
            return ['ids' => array_map(intval(...), $value['ids'])];
        }

        // {"id": 42} format (single media object)
        if (is_array($value) && isset($value['id'])) {
            return ['ids' => [(int) $value['id']]];
        }

        // Plain array of integers [100, 101]
        if (is_array($value) && isset($value[0])) {
            return ['ids' => array_map(intval(...), $value)];
        }

        // String input — try to decode
        if (is_string($value)) {
            $trimmed = trim($value);

            // Try JSON decode first
            $decoded = json_decode($trimmed, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                if (is_array($decoded)) {
                    // {"ids": [...]} already correct
                    if (isset($decoded['ids'])) {
                        return ['ids' => array_map(intval(...), $decoded['ids'])];
                    }

                    // {"id": 42} single media
                    if (isset($decoded['id'])) {
                        return ['ids' => [(int) $decoded['id']]];
                    }

                    // [100, 101] plain array
                    if (isset($decoded[0])) {
                        return ['ids' => array_map(intval(...), $decoded)];
                    }
                }

                // Single integer decoded from string
                if (is_int($decoded)) {
                    return ['ids' => [$decoded]];
                }
            }

            // Plain numeric string "42"
            if (is_numeric($trimmed)) {
                return ['ids' => [(int) $trimmed]];
            }
        }

        // Integer input
        if (is_int($value)) {
            return ['ids' => [$value]];
        }

        // Fallback: empty
        return ['ids' => []];
    }

    /**
     * Build block structure for simple content parameter.
     * For complex blocks with nested items, use the 'items' parameter instead.
     *
     * @return array<string, mixed>
     */
    private function buildBlock(string $type, string $headline, string $content): array
    {
        // Blocks that use 'description' field
        $descriptionBlocks = [
            'hl-des', 'hero', 'hero-startpage', 'hero-image-right', 'heroslider',
            'cta-button', 'feature', 'feature-default', 'feature-with-icons',
            'image-gallery', 'images-with-heading-and-description', 'team',
            'consultant', 'contact', 'chat', 'introduction', 'table',
        ];

        // Blocks that use nested 'items' array
        $itemsBlocks = ['headline-paragraphs', 'formats', 'logo-gallary'];

        // Blocks that use 'faqs' array
        $faqBlocks = ['faq'];

        if (in_array($type, $descriptionBlocks, true)) {
            $block = ['type' => $type];
            if ($headline !== '') {
                $block['headline'] = $headline;
            }

            if ($content !== '') {
                $block['description'] = $content;
            }

            return $block;
        }

        if (in_array($type, $itemsBlocks, true)) {
            $block = ['type' => $type];
            if ($headline !== '') {
                $block['headline'] = $headline;
            }

            if ($content !== '') {
                $block['items'] = [
                    ['type' => 'description', 'description' => $content],
                ];
            }

            return $block;
        }

        if (in_array($type, $faqBlocks, true)) {
            $block = ['type' => $type];
            if ($headline !== '' || $content !== '') {
                $block['faqs'] = [
                    ['headline' => $headline, 'subline' => $content],
                ];
            }

            return $block;
        }

        // Quote block: content → text, headline → author
        if ($type === 'quote') {
            $block = ['type' => $type];
            if ($content !== '') {
                $block['text'] = $content;
            }

            if ($headline !== '') {
                $block['author'] = $headline;
            }

            return $block;
        }

        // For all other block types, preserve the type and use common properties
        $block = ['type' => $type];
        if ($headline !== '') {
            $block['headline'] = $headline;
        }

        if ($content !== '') {
            $block['description'] = $content;
        }

        return $block;
    }

    /**
     * Resolve literal unicode escapes (\uXXXX) in a string to actual UTF-8 characters.
     *
     * MCP transport may deliver top-level string parameters with literal \uXXXX sequences
     * instead of resolved unicode characters. Items go through json_decode() which handles
     * this automatically, but top-level params like headline, author, etc. do not.
     */
    private function unescapeUnicode(string $value): string
    {
        if (!str_contains($value, '\\u')) {
            return $value;
        }

        $decoded = json_decode('"' . str_replace('"', '\\"', $value) . '"');

        if (!is_string($decoded)) {
            throw new InvalidArgumentException(
                'Failed to decode unicode escapes in: ' . mb_substr($value, 0, 100)
            );
        }

        return $decoded;
    }
}
