<?php

declare(strict_types=1);

namespace App\Sulu\Block;

/**
 * Registry of block type schemas for Sulu content blocks.
 *
 * Hardcoded schemas matching XML configs in config/templates/includes/tailwind/blocks/*.xml
 * Using const array per Symfony best practices (constructor injection, no global state).
 *
 * WHY HARDCODED SCHEMAS (NOT AUTO-GENERATED):
 * ===========================================
 * These schemas are intentionally hardcoded, not parsed from XML files.
 *
 * 1. MCP server needs instant access without file I/O on every request
 * 2. Sulu's template XML format is complex with inheritance and includes
 * 3. Schema rarely changes - manual sync is acceptable tradeoff
 * 4. Allows adding MCP-specific metadata (e.g., nested key names)
 *
 * WHEN ADDING NEW BLOCK TYPES:
 * - Add entry to SCHEMAS constant below
 * - Match property names exactly from XML config
 * - Note custom nested names: FAQ uses 'faqs', table uses 'rows', etc.
 *
 * DO NOT attempt to:
 * - Auto-parse from config/templates/includes/tailwind/blocks/*.xml
 * - Use Sulu's StructureMetadataFactory or similar
 * - Generate at runtime from Sulu's ContentTypeManager
 *
 * @see https://symfony.com/doc/current/best_practices.html
 */
final class BlockTypeRegistry
{
    /**
     * Authoritative field-type rules for block fields (single source of truth).
     *
     * Consumed by the sulu_pages tool description; llms.txt and
     * prompts/nca-content-marketing-assistant.md reference it instead of
     * duplicating the rules. Sulu text_editor fields store HTML (the admin
     * editor adds <p> itself) — via MCP, plain prose goes in without <p>
     * and code is plain text end to end.
     */
    public const FIELD_TYPES_RULE = 'FIELD TYPES: description, descriptiontwo and html are rich-text fields. Write plain prose — do NOT wrap in <p> tags, each description item renders as its own paragraph. Structural HTML (strong, ul, h3, a) is allowed when needed. code is plain text only — real newlines (\n) and leading spaces are preserved, the template renders it as a code block. Never put <p>, <br> or &nbsp; inside code. Write angle brackets as-is (< and >) — storage escapes them automatically, never pre-escape as &lt;. All other fields (headline, subline, buttonText, title) are plain text and MUST NOT contain tags.';

    /**
     * Human-readable descriptions of each block type for MCP documentation.
     */
    public const DESCRIPTIONS = [
        // === CONTENT BLOCKS ===
        'headline-paragraphs' => 'Primary block for tutorials with mixed text and code. Uses items[] array with type: description or code.',
        'faq' => 'FAQ section with expandable questions/answers. Entries passed via the items parameter on add_block/append_to_block/update_block; stored as faqs[]. Only update_blocks accepts the faqs key directly.',
        'code' => 'Standalone code snippet block with syntax highlighting.',
        'introduction' => 'Page introduction with headline, two description fields, and optional items.',
        'table' => 'Data table with 3 columns. Rows passed via the items parameter on add_block/append_to_block/update_block; stored as rows[]. Only update_blocks accepts the rows key directly.',
        'quote' => 'Standalone quote block with structured attribution. Renders as <blockquote> with <figcaption>. Required fields: text, author, source (mandatory in the template XML - missing them makes the page unsaveable in the Sulu admin with "The form contains invalid values"). Optional: role, date, url.',

        // === HERO BLOCKS ===
        'hero' => 'Full-width hero banner with image, headline, description, and CTA button.',
        'hero-startpage' => 'Homepage hero with image, two text areas, description, and dual CTAs.',
        'hero-image-right' => 'Hero with image on right side. Uses items[] for multiple CTAs.',
        'heroslider' => 'Image slider with headline, description, and page links.',

        // === CTA BLOCKS ===
        'cta-button' => 'Call-to-action section with headline, description, and up to 2 buttons.',
        'button' => 'Simple button with text and URL.',

        // === FEATURE BLOCKS ===
        'feature' => 'Feature showcase with subline, headline, description, and nested items.',
        'feature-default' => 'Standard feature grid with headline, description, and items.',
        'feature-with-icons' => 'Feature list with icons. Uses items[] with headline and text.',
        'formats' => 'Format showcase with icons, headlines, and descriptions.',

        // === IMAGE BLOCKS ===
        'image' => 'One or more images side by side, rendered in the order of ids, e.g. {"ids":[1929,1930]}. One image takes the full width, two or three share a row, a fourth wraps; on mobile all images stack.',
        'image-gallery' => 'Image gallery with headline and description.',
        'images-with-heading-and-description' => 'Image with overlay text.',
        'image-with-flags' => 'Image with language flags. Flags passed via the items parameter; stored as flags[]. Only update_blocks accepts the flags key directly.',
        'logo-gallary' => 'Logo carousel/gallery. Uses items[] with headline, url, image.',
        'excerpt-image' => 'Page excerpt with featured image.',

        // === CARD BLOCKS ===
        'card-trio' => '1-3 card section with icons, badges, tags, and links. Header: subline, headline, description. Cards[]: type:"card", icon (code|users|cog|rocket|shield|heart|star|check|universal-access|microchip|bar-chart|lightbulb-o), title, description, tags[] with type:"tag" and text, linkText, linkPage (UUID), badgeType (none|urgent|warning|success|info), badgeText. CTA: ctaText, ctaButtonText, ctaButtonPage (UUID).',

        // === CONTACT BLOCKS ===
        'team' => 'Team section with headline, description, and organisation.',
        'consultant' => 'Consultant profile with organisation and description.',
        'contact' => 'Contact block referencing snippets. Requires snippet UUIDs.',
        'chat' => 'Chat/messaging CTA block.',

        // === NAVIGATION BLOCKS ===
        'highlights' => 'Content highlights referencing snippets.',
        'related-content-by-page-tag' => 'Related content based on page tags.',
        'subpages-overview' => 'List of child pages as card grid. Default: progressive loading via load-more button "Mehr zeigen 6/24" — first 6 cards visible, each click reveals 6 more, button disappears when all shown. disableLoading (checkbox, default false): true renders all cards at once without the button (for overview pages).',
        'table-of-contents' => 'Auto-generated table of contents.',
        'latest-articles' => 'Automatically lists the 6 most recently created published pages in the webspace, rendered as a 3-column card grid (matches highlights visual style). Optional headline field. No editor data source required.',

        // === EXTERNAL BLOCKS ===
        'html-raw' => 'Raw HTML block for embedding iframes, videos, and custom HTML content.',
        'youtube-from-channel' => 'YouTube playlist embed from channel.',
        'wordpressposts' => 'WordPress posts feed.',

        // === LEGACY ===
        'hl-des' => 'Simple headline and description block (legacy, prefer headline-paragraphs).',

        // === PAGE REFERENCE ===
        'page-teaser' => 'Internal page teaser displaying SEO/excerpt data (title, description, image) from a referenced page. Description uses SEO description with excerpt fallback. Params: page (UUID, required), buttonText (default: "Mehr erfahren"), showImage (default: true).',

        // === QUALIFIED CONTACT ===
        'qualified-contact' => 'Multi-step qualified contact wizard (service selection → tech details → contact → success). 3 services: PHP Refactoring, Barrierefreies Webdesign, Vibe Coding für Production. Rendered via LiveComponent with mobile and desktop layouts.',

        // === WORKSHOP ===
        'workshop-offer' => 'Workshop offer section rendered from a workshop_offer snippet (offer = snippet UUID, mandatory, only workshop_offer snippets selectable). Two columns: offer (eyebrow, headline, text, 2-4 numbered steps, contact person, button to target page) and facts from the workshop_facts default snippet assigned to the workshop_facts webspace snippet area. Renders nothing when the target page is unpublished or no offer is set.',

        // === EVENT ===
        'hockenheim' => 'Hockenheimring workshop slide deck: 6 static content slides plus an optional gallery slide fed by the bilder smart_content (media folder, managed via admin UI). Optional nested story chapters render a hidden 3D cylinder modal (cylinder_controller). Chapters are passed via the items parameter on add_block/append_to_block/update_block; stored as story[]. Chapter fields: time, metaIcon (Material Symbol name, e.g. speed), metaText, metaBadge, accent (emerald, amber, purple or cyan), kicker, title, description, image and image2 (media, image2 optional — one image renders full width, two side by side; accept a media ID (42), {"id":42} or {"ids":[42]} and are stored as {"ids":[...]}), imageBadge, imageBadge2, check1, check2, focus. MEILENSTEIN numbering and the n / N counter are generated automatically.',
    ];

    /**
     * Example data structures for each block type.
     * These show the correct format for creating blocks via MCP.
     */
    public const EXAMPLES = [
        // === CONTENT BLOCKS ===
        'headline-paragraphs' => [
            'type' => 'headline-paragraphs',
            'headline' => 'Tutorial Section',
            'items' => [
                ['type' => 'description', 'description' => 'Introduction text goes here.'],
                ['type' => 'code', 'code' => "function foo(): void\n{\n    echo 1;\n}", 'language' => 'php'],
                ['type' => 'description', 'description' => 'Explanation of the code above.'],
            ],
        ],
        'faq' => [
            'type' => 'faq',
            'faqs' => [
                ['type' => 'items', 'headline' => 'What is PHP?', 'subline' => 'PHP is a server-side scripting language.'],
                ['type' => 'items', 'headline' => 'How do I install it?', 'subline' => 'Use apt-get install php on Ubuntu.'],
            ],
        ],
        'code' => [
            'type' => 'code',
            'description' => 'echo "Hello World";',
        ],
        'introduction' => [
            'type' => 'introduction',
            'headline' => 'Welcome',
            'description' => 'First paragraph.',
            'descriptiontwo' => 'Second paragraph.',
            'items' => [
                ['type' => 'items', 'description' => 'Item text.'],
            ],
        ],
        'table' => [
            'type' => 'table',
            'headline' => 'Comparison Table',
            'description' => 'Overview of options.',
            'columnheader1' => 'Feature',
            'columnheader2' => 'Option A',
            'columnheader3' => 'Option B',
            'rows' => [
                ['type' => 'row', 'cell1' => 'Price', 'cell2' => '$10', 'cell3' => '$20'],
                ['type' => 'row', 'cell1' => 'Support', 'cell2' => 'Email', 'cell3' => '24/7'],
            ],
        ],
        'quote' => [
            'type' => 'quote',
            'text' => 'KI wird die Arbeitswelt nicht sanft transformieren.',
            'author' => 'Dario Amodei',
            'role' => 'CEO Anthropic',
            'source' => 'via Business Punk',
            'date' => '28. Januar 2026',
            'url' => 'https://example.com/article',
        ],

        // === HERO BLOCKS ===
        'hero' => [
            'type' => 'hero',
            'image' => ['id' => 1],
            'headline' => 'Hero Title',
            'description' => 'Hero description text.',
            'buttonText' => 'Learn More',
            'url' => '/page',
        ],
        'hero-startpage' => [
            'type' => 'hero-startpage',
            'image' => ['id' => 1],
            'textone' => 'Main Headline',
            'texttwo' => 'Subheadline',
            'description' => 'Description',
            'buttonText' => 'Primary CTA',
            'buttonLink' => '/primary',
            'buttonTextTwo' => 'Secondary CTA',
            'url' => '/secondary',
        ],
        'hero-image-right' => [
            'type' => 'hero-image-right',
            'image' => ['id' => 1],
            'headline' => 'Feature Title',
            'description' => 'Feature description.',
            'items' => [
                ['type' => 'items', 'headline' => 'CTA', 'text' => 'Description', 'buttonText' => 'Click', 'buttonLink' => '/link', 'url' => '/url'],
            ],
        ],
        'heroslider' => [
            'type' => 'heroslider',
            'headline' => 'Slider Title',
            'description' => 'Slider description.',
            'pageurl1' => '/page1',
            'pageurl2' => '/page2',
            'images' => [['id' => 1], ['id' => 2]],
        ],

        // === CTA BLOCKS ===
        'cta-button' => [
            'type' => 'cta-button',
            'headline' => 'Ready to Start?',
            'description' => 'Join us today.',
            'text' => 'Get Started',
            'url' => '/signup',
            'texttwo' => 'Learn More',
            'urltwo' => '/about',
        ],
        'button' => [
            'type' => 'button',
            'buttonText' => 'Click Here',
            'url' => '/destination',
        ],

        // === FEATURE BLOCKS ===
        'feature' => [
            'type' => 'feature',
            'subline' => 'Our Features',
            'headline' => 'Why Choose Us',
            'description' => 'Feature overview.',
            'items' => [
                ['type' => 'items', 'headline' => 'Fast', 'description' => 'Lightning speed.'],
                ['type' => 'items', 'headline' => 'Secure', 'description' => 'Bank-level security.'],
            ],
        ],
        'feature-default' => [
            'type' => 'feature-default',
            'headline' => 'Features',
            'description' => 'What we offer.',
            'items' => [
                ['type' => 'items', 'headline' => 'Feature 1', 'description' => 'Description 1.'],
            ],
        ],
        'feature-with-icons' => [
            'type' => 'feature-with-icons',
            'headline' => 'Key Benefits',
            'description' => 'Overview.',
            'items' => [
                ['type' => 'items', 'headline' => 'Benefit 1', 'text' => 'Description text'],
            ],
        ],
        'formats' => [
            'type' => 'formats',
            'headline' => 'Available Formats',
            'description' => 'Choose your format.',
            'items' => [
                ['type' => 'items', 'icon' => 'pdf', 'headline' => 'PDF', 'description' => 'Download as PDF.'],
            ],
        ],

        // === IMAGE BLOCKS ===
        'image' => [
            'type' => 'image',
            'image' => ['ids' => [1, 2]],
        ],
        'image-gallery' => [
            'type' => 'image-gallery',
            'headline' => 'Gallery',
            'description' => 'Our work.',
            'image' => [['id' => 1], ['id' => 2], ['id' => 3]],
        ],
        'images-with-heading-and-description' => [
            'type' => 'images-with-heading-and-description',
            'image' => ['id' => 1],
            'headline' => 'Image Title',
            'description' => 'Image caption.',
        ],
        'image-with-flags' => [
            'type' => 'image-with-flags',
            'headline' => 'Available Languages',
            'image' => ['id' => 1],
            'flags' => [
                ['type' => 'flag', 'language' => 'en', 'url' => '/en'],
                ['type' => 'flag', 'language' => 'de', 'url' => '/de'],
            ],
        ],
        'logo-gallary' => [
            'type' => 'logo-gallary',
            'headline' => 'Our Partners',
            'items' => [
                ['type' => 'items', 'headline' => 'Partner 1', 'url' => 'https://partner1.com', 'image' => ['id' => 1]],
            ],
        ],
        'excerpt-image' => [
            'type' => 'excerpt-image',
            'headline' => 'Featured Content',
        ],

        // === CARD BLOCKS ===
        'card-trio' => [
            'type' => 'card-trio',
            'subline' => 'Our Services',
            'headline' => 'What We Offer',
            'description' => 'Choose from our specialized services.',
            'cards' => [
                [
                    'type' => 'card',
                    'icon' => 'code',
                    'title' => 'Development',
                    'description' => 'Custom software development.',
                    'tags' => [['type' => 'tag', 'text' => 'PHP'], ['type' => 'tag', 'text' => 'Symfony']],
                    'linkText' => 'Learn more',
                    'linkPage' => 'page-uuid-here',
                    'badgeType' => 'none',
                    'badgeText' => '',
                ],
                [
                    'type' => 'card',
                    'icon' => 'users',
                    'title' => 'Consulting',
                    'description' => 'Expert consulting services.',
                    'tags' => [['type' => 'tag', 'text' => 'Strategy']],
                    'linkText' => 'Get started',
                    'linkPage' => 'page-uuid-here',
                    'badgeType' => 'success',
                    'badgeText' => 'Popular',
                ],
                [
                    'type' => 'card',
                    'icon' => 'rocket',
                    'title' => 'Training',
                    'description' => 'Professional training courses.',
                    'tags' => [['type' => 'tag', 'text' => 'Workshop']],
                    'linkText' => 'Book now',
                    'linkPage' => 'page-uuid-here',
                    'badgeType' => 'urgent',
                    'badgeText' => 'New',
                ],
            ],
            'ctaText' => 'Need help choosing?',
            'ctaButtonText' => 'Contact Us',
            'ctaButtonPage' => 'page-uuid-here',
        ],

        // === CONTACT BLOCKS ===
        'team' => [
            'type' => 'team',
            'headline' => 'Our Team',
            'description' => 'Meet the experts.',
            'organisation' => ['c1', 'c38'],
        ],
        'consultant' => [
            'type' => 'consultant',
            'organisation' => ['c7'],
            'description' => 'Expert consulting services.',
        ],
        'contact' => [
            'type' => 'contact',
            'snippets' => ['uuid-of-contact-snippet'],
            'description' => 'Contact us.',
        ],
        'chat' => [
            'type' => 'chat',
            'headline' => 'Need Help?',
            'description' => 'Start a conversation.',
        ],

        // === NAVIGATION BLOCKS ===
        'highlights' => [
            'type' => 'highlights',
            'snippets' => ['uuid-of-highlight-snippet'],
        ],
        'related-content-by-page-tag' => [
            'type' => 'related-content-by-page-tag',
            'snippets' => ['uuid-of-tag-snippet'],
        ],
        'subpages-overview' => [
            'type' => 'subpages-overview',
            'items' => '{"dataSource":"uuid-of-source-page","includeSubFolders":true}',
            'disableLoading' => false,
        ],
        'table-of-contents' => [
            'type' => 'table-of-contents',
            'headline' => 'Contents',
        ],
        'latest-articles' => [
            'type' => 'latest-articles',
            'headline' => 'Latest Articles',
        ],

        // === EXTERNAL BLOCKS ===
        'html-raw' => [
            'type' => 'html-raw',
            'html' => '<iframe src="https://www.youtube.com/embed/VIDEO_ID" frameborder="0" allowfullscreen></iframe>',
        ],
        'youtube-from-channel' => [
            'type' => 'youtube-from-channel',
            'headline' => 'Our Videos',
            'subline' => 'Watch and learn',
            'playlistid' => 'PLxxxxxxxx',
        ],
        'wordpressposts' => [
            'type' => 'wordpressposts',
            'headline' => 'Latest Blog Posts',
        ],

        // === LEGACY ===
        'hl-des' => [
            'type' => 'hl-des',
            'headline' => 'Section Title',
            'description' => 'Section content.',
        ],

        // === PAGE REFERENCE ===
        'page-teaser' => [
            'type' => 'page-teaser',
            'page' => 'uuid-of-target-page',
            'buttonText' => 'Mehr erfahren',
            'showImage' => true,
        ],
        'qualified-contact' => [
            'type' => 'qualified-contact',
            'headline' => 'Lass uns sprechen',
            'subline' => 'Finde das passende Angebot für dein Projekt — in 3 Schritten zur maßgeschneiderten Lösung.',
        ],
        'workshop-offer' => [
            'type' => 'workshop-offer',
            'offer' => 'uuid-of-workshop-offer-snippet',
        ],
        'hockenheim' => [
            'type' => 'hockenheim',
            'story' => [
                [
                    'type' => 'chapter',
                    'time' => 'Tag 1 • 09:30 – 14:00 Uhr',
                    'metaIcon' => 'speed',
                    'metaText' => '20.09s Rundenzeit',
                    'metaBadge' => 'Box 12 Paddock',
                    'accent' => 'emerald',
                    'kicker' => '// Highspeed & Clean Architecture',
                    'title' => 'Theorie, Setup & Ideallinie im Qualifying',
                    'description' => 'Vormittags intensives Vibe Coding & MCP Architecture in Box 12. Nachmittags Qualifying mit 48V Elektro-Karts auf dem LED Timing-Tower.',
                    'image' => ['id' => 1],
                    'imageBadge' => '48V Drift Qualifying',
                    'image2' => ['id' => 2],
                    'imageBadge2' => 'LED Tower',
                    'check1' => 'Claude Code Setup',
                    'check2' => 'Instant Torque',
                    'focus' => 'Prompt Injection, Test Driven AI',
                ],
            ],
        ],
    ];

    /**
     * Block type schemas with properties, nested blocks, and encoding metadata.
     *
     * Format:
     * 'type' => [
     *     'properties' => [...],           // Top-level property names
     *     'nested' => 'nestedBlockName',   // Name of nested block array (e.g., 'items', 'faqs', 'rows')
     *     'nestedProperties' => [...],     // Property names within nested items
     *     'encoding' => [...],             // Property encoding: 'json', 'reference', 'raw', 'code' (default: 'string')
     *     'nestedEncoding' => [...],       // Nested property encoding (same types)
     * ]
     *
     * Encoding types:
     * - 'string' (default): Plain string storage
     * - 'json': JSON-encoded array (image, images, settings)
     * - 'reference': PHPCR multi-valued Reference (snippets)
     * - 'contact': multi-valued String of c<id> contact refs (team/consultant organisation)
     * - 'code': HTML entity encoded for text_editor (code fields)
     * - 'raw': Store as-is without transformation (html)
     */
    public const SCHEMAS = [
        // === CONTENT BLOCKS ===
        'headline-paragraphs' => [
            'properties' => ['headline'],
            'nested' => 'items',
            'nestedType' => 'description',  // XML default-type, can also be 'code'
            'nestedProperties' => ['type', 'description', 'code', 'language'],
            'nestedEncoding' => ['code' => 'code'],
        ],
        'faq' => [
            'properties' => [],
            'nested' => 'faqs',  // NOT "items"!
            'nestedType' => 'items',  // XML default-type - NOT 'faq'!
            'nestedProperties' => ['headline', 'subline'],  // NOT "description"!
        ],
        'code' => [
            'properties' => ['description'],
        ],
        'introduction' => [
            'properties' => ['headline', 'description', 'descriptiontwo'],
            'nested' => 'items',
            'nestedType' => 'items',  // XML default-type
            'nestedProperties' => ['description'],
        ],
        'table' => [
            'properties' => ['headline', 'description', 'columnheader1', 'columnheader2', 'columnheader3'],
            'nested' => 'rows',  // NOT "items"!
            'nestedType' => 'row',  // XML default-type
            'nestedProperties' => ['cell1', 'cell2', 'cell3'],
        ],
        'quote' => [
            'properties' => ['text', 'author', 'role', 'source', 'date', 'url'],
        ],

        // === EVENT ===
        'hockenheim' => [
            'properties' => ['internalNote'],
            'nested' => 'story',
            'nestedType' => 'chapter',  // XML default-type
            'nestedProperties' => ['type', 'time', 'metaIcon', 'metaText', 'metaBadge', 'accent', 'kicker', 'title', 'description', 'image', 'imageBadge', 'image2', 'imageBadge2', 'check1', 'check2', 'focus'],
            'nestedEncoding' => ['image' => 'json', 'image2' => 'json'],
        ],

        // === HERO BLOCKS ===
        'hero' => [
            'properties' => ['image', 'headline', 'description', 'buttonText', 'url'],
            'encoding' => ['image' => 'json'],
        ],
        'hero-startpage' => [
            'properties' => ['image', 'textone', 'texttwo', 'description', 'buttonText', 'buttonLink', 'buttonTextTwo', 'url'],
            'encoding' => ['image' => 'json'],
        ],
        'hero-image-right' => [
            'properties' => ['image', 'headline', 'description'],
            'encoding' => ['image' => 'json'],
            'nested' => 'items',
            'nestedType' => 'items',  // XML default-type
            'nestedProperties' => ['headline', 'text', 'buttonText', 'buttonLink', 'url'],
        ],
        'heroslider' => [
            'properties' => ['headline', 'description', 'pageurl1', 'pageurl2', 'images'],
            'encoding' => ['images' => 'json'],
        ],

        // === CTA BLOCKS ===
        'cta-button' => [
            'properties' => ['headline', 'description', 'text', 'url', 'texttwo', 'urltwo'],
        ],
        'button' => [
            'properties' => ['buttonText', 'url'],
        ],

        // === FEATURE BLOCKS ===
        'feature' => [
            'properties' => ['subline', 'headline', 'description'],
            'nested' => 'items',
            'nestedType' => 'items',  // XML default-type
            'nestedProperties' => ['headline', 'description'],
        ],
        'feature-default' => [
            'properties' => ['headline', 'description'],
            'nested' => 'items',
            'nestedType' => 'items',  // XML default-type
            'nestedProperties' => ['headline', 'description'],
        ],
        'feature-with-icons' => [
            'properties' => ['headline', 'description'],
            'nested' => 'items',
            'nestedType' => 'items',  // XML default-type
            'nestedProperties' => ['headline', 'text'],
        ],
        'formats' => [
            'properties' => ['headline', 'description'],
            'nested' => 'items',
            'nestedType' => 'items',  // XML default-type
            'nestedProperties' => ['icon', 'headline', 'description'],
        ],

        // === IMAGE BLOCKS ===
        'image' => [
            'properties' => ['image'],
            'encoding' => ['image' => 'json'],
        ],
        'image-gallery' => [
            'properties' => ['headline', 'description', 'image'],
            'encoding' => ['image' => 'json'],
        ],
        'images-with-heading-and-description' => [
            'properties' => ['image', 'headline', 'description'],
            'encoding' => ['image' => 'json'],
        ],
        'image-with-flags' => [
            'properties' => ['headline', 'image'],
            'encoding' => ['image' => 'json'],
            'nested' => 'flags',  // NOT "items"!
            'nestedType' => 'flag',  // XML default-type
            'nestedProperties' => ['language', 'url'],
        ],
        'logo-gallary' => [
            'properties' => ['headline'],
            'nested' => 'items',
            'nestedType' => 'items',  // XML default-type
            'nestedProperties' => ['headline', 'url', 'image'],
            'nestedEncoding' => ['image' => 'json'],
        ],
        'excerpt-image' => [
            'properties' => ['headline'],
        ],

        // === CARD BLOCKS ===
        'card-trio' => [
            'properties' => ['subline', 'headline', 'description', 'ctaText', 'ctaButtonText', 'ctaButtonPage'],
            'nested' => 'cards',
            'nestedType' => 'card',  // XML default-type
            'nestedProperties' => ['type', 'icon', 'title', 'description', 'tags', 'linkText', 'linkPage', 'badgeType', 'badgeText'],
        ],

        // === CONTACT BLOCKS ===
        'team' => [
            'properties' => ['headline', 'description', 'organisation'],
            // contact_account_selection: multi-valued String of c<id> refs,
            // NOT a PHPCR Reference (see team.xml / consultant.xml).
            'encoding' => ['organisation' => 'contact'],
        ],
        'consultant' => [
            'properties' => ['organisation', 'description'],
            'encoding' => ['organisation' => 'contact'],
        ],
        'contact' => [
            'properties' => ['snippets', 'description'],
            'encoding' => ['snippets' => 'reference'],
        ],
        'chat' => [
            'properties' => ['headline', 'description'],
        ],

        // === NAVIGATION BLOCKS ===
        'highlights' => [
            'properties' => ['snippets'],
            'encoding' => ['snippets' => 'reference'],
        ],
        'related-content-by-page-tag' => [
            'properties' => ['snippets'],
            'encoding' => ['snippets' => 'reference'],
        ],
        'subpages-overview' => [
            'properties' => ['items', 'disableLoading'],
            'encoding' => ['items' => 'json'],
        ],
        'table-of-contents' => [
            'properties' => ['headline'],
        ],
        'latest-articles' => [
            'properties' => ['headline'],
        ],

        // === EXTERNAL BLOCKS ===
        'html-raw' => [
            'properties' => ['html'],
            'encoding' => ['html' => 'raw'],
        ],
        'youtube-from-channel' => [
            'properties' => ['headline', 'subline', 'playlistid'],
        ],
        'wordpressposts' => [
            'properties' => ['headline'],
        ],

        // === LEGACY ===
        'hl-des' => [
            'properties' => ['headline', 'description'],
        ],

        // === PAGE REFERENCE ===
        'page-teaser' => [
            'properties' => ['page', 'buttonText', 'showImage'],
        ],
        'qualified-contact' => [
            'properties' => ['headline', 'subline'],
        ],

        // === WORKSHOP ===
        'workshop-offer' => [
            'properties' => ['offer'],
        ],
    ];

    /**
     * Block-schema families.
     *
     * Block type NAMES collide across the two block libraries shipped in this repo with
     * DIFFERENT field sets (quote, team and list mean different things), and PHPCR storage
     * only records the bare type string. Schemas must therefore be resolved per page template.
     *
     * - FAMILY_TAILWIND: config/templates/includes/tailwind/blocks/*.xml  (SCHEMAS)
     * - FAMILY_EDUGATE:  config/templates/includes/edugate/blocks/*.xml   (EDUGATE_OVERRIDES)
     */
    public const FAMILY_TAILWIND = 'tailwind';

    public const FAMILY_EDUGATE = 'edugate';

    /**
     * Page template -> schema family. Everything not listed uses FAMILY_TAILWIND.
     */
    private const TEMPLATE_FAMILY = [
        'training-detail' => self::FAMILY_EDUGATE,
    ];

    /**
     * The ONLY block types a training-detail page may contain.
     *
     * Matches the <type> list of config/templates/includes/edugate/blocks-training-detail.xml.
     * Used as an allow-list on write so tailwind-only types (faq, headline-paragraphs, ...)
     * cannot be added to a training-detail page: there is no
     * templates/includes/training-detail/blocks/<type>.html.twig for them, so publishing such a
     * block renders a 500.
     */
    public const EDUGATE_TYPES = [
        'hl-des', 'quote', 'buttons', 'list', 'schedule',
        'gallery', 'date', 'html', 'team', 'youtube-from-channel',
    ];

    /**
     * Types that live in their own collection rather than in `blocks`, so they are valid
     * schemas but must never be offered as a `blocks` entry.
     */
    public const EDUGATE_COLLECTION_TYPES = ['factItems'];

    /**
     * Edugate schemas that DIFFER from the tailwind entry of the same name.
     *
     * 'hl-des' and 'youtube-from-channel' are deliberately absent: they are field-for-field
     * identical to their tailwind counterparts, so they resolve to SCHEMAS via schema().
     */
    public const EDUGATE_OVERRIDES = [
        // Not part of the `blocks` collection: factItems is training-detail's own block
        // collection, stored under the i18n:{locale}-factItems prefix.
        'factItems' => [
            'properties' => ['headline', 'description'],
        ],
        // tailwind's quote is text/author/role/source/date/url - completely different.
        'quote' => [
            'properties' => ['headline', 'description', 'name', 'company'],
        ],
        'buttons' => [
            'properties' => ['buttonText', 'pdfTarget', 'downloadText'],
            'encoding' => ['pdfTarget' => 'json'],
        ],
        'gallery' => [
            'properties' => ['headline', 'image'],
            'encoding' => ['image' => 'json'],
        ],
        // 'date' here is a rich-text field, not a date literal.
        'date' => [
            'properties' => ['headline', 'date'],
        ],
        'html' => [
            'properties' => ['html'],
            'encoding' => ['html' => 'raw'],
        ],
        // tailwind's team uses 'description'; edugate uses 'subline'.
        'team' => [
            'properties' => ['subline', 'headline', 'organisation'],
            'encoding' => ['organisation' => 'contact'],
        ],
        // tailwind's list is subline/headline/description with different nesting.
        'list' => [
            'properties' => ['headline'],
            'nested' => 'items',
            'nestedType' => 'single_item',  // XML type name - NOT 'items'!
            'nestedProperties' => ['description'],
        ],
        // dayOneItems/dayTwoItems are nested collections written through the same
        // top-level isNestedArray path as card-trio's card1Tags/card2Tags/card3Tags.
        // Both share nestedProperties because their inner types are identical.
        'schedule' => [
            'properties' => [
                'headline',
                'dayOneHeadline', 'dayOneItems',
                'dayTwoHeadline', 'dayTwoItems',
            ],
            'nestedProperties' => ['title', 'status'],
            'nestedTypes' => ['dayOneItems' => 'dayOneItems', 'dayTwoItems' => 'dayTwoItems'],
        ],
    ];

    /**
     * Descriptions for the edugate family (training-detail pages).
     *
     * Only types whose meaning differs from the tailwind entry of the same name are listed;
     * the rest fall through to DESCRIPTIONS.
     */
    public const EDUGATE_DESCRIPTIONS = [
        'hl-des' => 'Headline plus rich-text description. The default block of a training-detail page, and the one the page builds its table of contents from.',
        'quote' => 'Testimonial. headline and description (rich text) carry the quote, name and company the attribution. NOTE: unrelated to the tailwind quote block, which uses text/author/source.',
        'buttons' => 'Call-to-action row. buttonText is the booking label; pdfTarget selects a PDF from the media library and downloadText labels that download.',
        'gallery' => 'Headline plus an image gallery (media_selection, multiple images).',
        'date' => 'Headline plus a rich-text date/scheduling note. date is RICH TEXT, not a date literal.',
        'html' => 'Raw HTML block, stored verbatim. Used for embeds.',
        'team' => 'Trainer/team section: subline, headline and a contact selection. NOTE: uses subline where the tailwind team block uses description.',
        'list' => 'Headline plus items[], each item a single rich-text description. NOTE: unrelated to the tailwind list block.',
        'schedule' => 'Two-day agenda. headline, then dayOneHeadline + dayOneItems[] and dayTwoHeadline + dayTwoItems[]. Each item has title (plain text) and status, which MUST be one of: theory, team, live.',
        'youtube-from-channel' => 'YouTube playlist section: headline, subline and playlistid.',
    ];

    /**
     * Examples for the edugate family, surfaced by list_block_types/get_block_schema.
     */
    public const EDUGATE_EXAMPLES = [
        'hl-des' => [
            'type' => 'hl-des',
            'headline' => 'Was du lernst',
            'description' => 'Du schreibst ab Tag eins eigene Tests und bekommst direktes Feedback.',
        ],
        'quote' => [
            'type' => 'quote',
            'headline' => 'Bestes Training seit Jahren',
            'description' => 'Das Team hat sofort umsetzen koennen, was wir gelernt haben.',
            'name' => 'Maria Schmidt',
            'company' => 'Beispiel GmbH',
        ],
        'buttons' => [
            'type' => 'buttons',
            'buttonText' => 'Jetzt Platz sichern',
            'downloadText' => 'Agenda als PDF',
            'pdfTarget' => ['ids' => [123]],
        ],
        'gallery' => [
            'type' => 'gallery',
            'headline' => 'Impressionen',
            'image' => ['ids' => [492, 483]],
        ],
        'date' => [
            'type' => 'date',
            'headline' => 'Termine',
            'date' => '12. bis 13. Maerz 2026, jeweils 09:00 bis 17:00 Uhr',
        ],
        'html' => [
            'type' => 'html',
            'html' => '<iframe src="https://www.youtube.com/embed/VIDEO_ID" frameborder="0" allowfullscreen></iframe>',
        ],
        'team' => [
            'type' => 'team',
            'subline' => 'Deine Trainer',
            'headline' => 'Wer dich begleitet',
            'organisation' => ['c1', 'c38'],
        ],
        'list' => [
            'type' => 'list',
            'headline' => 'Voraussetzungen',
            'items' => [
                ['description' => 'Grundkenntnisse in PHP'],
                ['description' => 'Ein eigener Laptop mit Docker'],
            ],
        ],
        'schedule' => [
            'type' => 'schedule',
            'headline' => 'Ablauf',
            'dayOneHeadline' => 'Tag 1',
            'dayOneItems' => [
                ['title' => 'Setup und erste Tests', 'status' => 'theory'],
                ['title' => 'Pair Programming', 'status' => 'team'],
            ],
            'dayTwoHeadline' => 'Tag 2',
            'dayTwoItems' => [
                ['title' => 'Refactoring am eigenen Code', 'status' => 'live'],
            ],
        ],
        'youtube-from-channel' => [
            'type' => 'youtube-from-channel',
            'headline' => 'Reviews',
            'subline' => 'Stimmen aus vergangenen Schulungen',
            'playlistid' => 'PLKrKzhBjw2Y88YH-UCWs6irEQfiGdzD2X',
        ],
    ];

    /**
     * Resolve the schema family for a page template.
     */
    public static function familyFor(?string $template): string
    {
        return self::TEMPLATE_FAMILY[$template ?? ''] ?? self::FAMILY_TAILWIND;
    }

    /**
     * Single resolution point for every schema lookup in this class.
     *
     * READ vs WRITE asymmetry is deliberate. For an edugate page this returns the edugate
     * schema, falling back to the identical tailwind entry for hl-des/youtube-from-channel.
     * For a type that is not part of the family at all it returns null, which makes
     * BlockValidator reject it on write. Reading such a block is handled by
     * schemaForRead(), so pre-existing out-of-family blocks stay visible and repairable.
     *
     * @return array{properties: array<string>, nested?: string, nestedType?: string, nestedProperties?: array<string>, encoding?: array<string, string>, nestedEncoding?: array<string, string>, nestedTypes?: array<string, string>}|null
     */
    private function schema(string $type, string $family): ?array
    {
        if ($family === self::FAMILY_EDUGATE) {
            if (!in_array($type, self::EDUGATE_TYPES, true)
                && !in_array($type, self::EDUGATE_COLLECTION_TYPES, true)
            ) {
                return null;
            }

            return self::EDUGATE_OVERRIDES[$type] ?? self::SCHEMAS[$type] ?? null;
        }

        return self::SCHEMAS[$type] ?? null;
    }

    /**
     * Schema to use when READING stored content.
     *
     * Two published training-detail pages already carry tailwind blocks (faq,
     * headline-paragraphs) that were written before family validation existed. Reading them
     * through the strict family resolver would silently drop their content, so reads fall back
     * to the other family and surface what is actually stored. Writes stay strict.
     *
     * @return array{properties: array<string>, nested?: string, nestedType?: string, nestedProperties?: array<string>, encoding?: array<string, string>, nestedEncoding?: array<string, string>, nestedTypes?: array<string, string>}|null
     */
    public function getSchemaForRead(string $type, string $family = self::FAMILY_TAILWIND): ?array
    {
        return $this->schema($type, $family)
            ?? $this->schema($type, $family === self::FAMILY_EDUGATE ? self::FAMILY_TAILWIND : self::FAMILY_EDUGATE);
    }

    /**
     * Get full schema for a block type.
     *
     * @return array{properties: array<string>, nested?: string, nestedType?: string, nestedProperties?: array<string>, encoding?: array<string, string>, nestedEncoding?: array<string, string>, nestedTypes?: array<string, string>}|null
     */
    public function getSchema(string $type, string $family = self::FAMILY_TAILWIND): ?array
    {
        return $this->schema($type, $family);
    }

    /**
     * Check if block type has nested items.
     */
    public function hasNested(string $type, string $family = self::FAMILY_TAILWIND): bool
    {
        return isset($this->schema($type, $family)['nested']);
    }

    /**
     * Get the name of the nested block array (e.g., 'items', 'faqs', 'rows').
     */
    public function getNestedName(string $type, string $family = self::FAMILY_TAILWIND): ?string
    {
        return $this->schema($type, $family)['nested'] ?? null;
    }

    /**
     * Get the type value for nested items (e.g., 'items', 'card', 'row').
     *
     * This matches the default-type in the XML config and is used by BlockWriter
     * to set the correct type value when writing nested block items.
     */
    public function getNestedType(string $type, string $family = self::FAMILY_TAILWIND): ?string
    {
        return $this->schema($type, $family)['nestedType'] ?? null;
    }

    /**
     * Get top-level property names for a block type.
     *
     * @return array<string>
     */
    public function getProperties(string $type, string $family = self::FAMILY_TAILWIND): array
    {
        return $this->schema($type, $family)['properties'] ?? [];
    }

    /**
     * Get nested item property names for a block type.
     *
     * @return array<string>
     */
    public function getNestedProperties(string $type, string $family = self::FAMILY_TAILWIND): array
    {
        return $this->schema($type, $family)['nestedProperties'] ?? [];
    }

    /**
     * Get all registered block type names.
     *
     * @return array<string>
     */
    public function getAllTypes(string $family = self::FAMILY_TAILWIND): array
    {
        return $family === self::FAMILY_EDUGATE
            ? self::EDUGATE_TYPES
            : array_keys(self::SCHEMAS);
    }

    /**
     * Check if a block type is registered.
     */
    public function hasType(string $type, string $family = self::FAMILY_TAILWIND): bool
    {
        // Collection-only types (factItems) have a schema so their own collection can be
        // read and written, but they are not valid entries of the `blocks` collection.
        if (in_array($type, self::EDUGATE_COLLECTION_TYPES, true)) {
            return false;
        }

        return $this->schema($type, $family) !== null;
    }

    /**
     * Get count of registered block types.
     */
    public function count(string $family = self::FAMILY_TAILWIND): int
    {
        return $family === self::FAMILY_EDUGATE
            ? count(self::EDUGATE_TYPES)
            : count(self::SCHEMAS);
    }

    /**
     * Get human-readable description of a block type.
     */
    public function getDescription(string $type, string $family = self::FAMILY_TAILWIND): ?string
    {
        if ($family === self::FAMILY_EDUGATE) {
            return self::EDUGATE_DESCRIPTIONS[$type] ?? self::DESCRIPTIONS[$type] ?? null;
        }

        return self::DESCRIPTIONS[$type] ?? null;
    }

    /**
     * Get example data structure for a block type.
     *
     * @return array<string, mixed>|null
     */
    public function getExample(string $type, string $family = self::FAMILY_TAILWIND): ?array
    {
        if ($family === self::FAMILY_EDUGATE) {
            return self::EDUGATE_EXAMPLES[$type] ?? null;
        }

        return self::EXAMPLES[$type] ?? null;
    }

    /**
     * Get all descriptions.
     *
     * @return array<string, string>
     */
    public function getAllDescriptions(): array
    {
        return self::DESCRIPTIONS;
    }

    /**
     * Get all examples.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getAllExamples(): array
    {
        return self::EXAMPLES;
    }

    /**
     * Get encoding type for a top-level property.
     *
     * @return string One of: 'string' (default), 'json', 'reference', 'code', 'raw'
     */
    public function getPropertyEncoding(string $type, string $property, string $family = self::FAMILY_TAILWIND): string
    {
        return $this->schema($type, $family)['encoding'][$property] ?? 'string';
    }

    /**
     * Get encoding type for a nested property.
     *
     * @return string One of: 'string' (default), 'json', 'reference', 'code', 'raw'
     */
    public function getNestedPropertyEncoding(string $type, string $property, string $family = self::FAMILY_TAILWIND): string
    {
        return $this->schema($type, $family)['nestedEncoding'][$property] ?? 'string';
    }

    /**
     * Check if a top-level property uses PHPCR Reference type.
     */
    public function isReferenceProperty(string $type, string $property, string $family = self::FAMILY_TAILWIND): bool
    {
        return $this->getPropertyEncoding($type, $property, $family) === 'reference';
    }

    /**
     * Check if a top-level property should be JSON-encoded.
     */
    public function isJsonProperty(string $type, string $property, string $family = self::FAMILY_TAILWIND): bool
    {
        return $this->getPropertyEncoding($type, $property, $family) === 'json';
    }

    /**
     * Check if a top-level property should be stored raw (no transformation).
     */
    public function isRawProperty(string $type, string $property, string $family = self::FAMILY_TAILWIND): bool
    {
        return $this->getPropertyEncoding($type, $property, $family) === 'raw';
    }

    /**
     * Check if a top-level property is valid for a block type.
     * Returns true if the property is in the schema's properties list.
     */
    public function isValidProperty(string $type, string $property, string $family = self::FAMILY_TAILWIND): bool
    {
        $schema = $this->schema($type, $family);
        if ($schema === null) {
            return false;
        }

        return in_array($property, $schema['properties'], true);
    }
}
