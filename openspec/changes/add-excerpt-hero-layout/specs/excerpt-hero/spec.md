## ADDED Requirements

### Requirement: Hero only when complete
The block SHALL activate the hero only when the page has an excerpt image and `heroHeadline`, exactly three published `heroTrust` snippets, `heroUse`, one published `heroWhy` snippet, both button texts and both published button pages are present. Whitespace only SHALL count as empty.

#### Scenario: All fields complete
- **WHEN** every hero field is valid and an excerpt image exists
- **THEN** the hero is shown and `heroHeadline` is the only H1

#### Scenario: Every headline block counts up
- **WHEN** the hero is active and the page contains any headline-bearing block (list, kudos, joboffer, listwithimages, pricing, overview-table, heroslider, hero-startpage, hero-default, hero, image-with-flags)
- **THEN** every one of those headlines renders as an H2, whatever position the block sits at

#### Scenario: First position with an active hero
- **WHEN** a `hero` or `image-with-flags` block is the first block of the page and the hero is active elsewhere in the block list
- **THEN** the block headline renders as an H2, not as an H1

#### Scenario: Pages without a hero keep their markup
- **WHEN** the hero is not active
- **THEN** a headline block before any text block keeps its H1, and a headline block after a text block counts up to H2 as the text blocks always did

#### Scenario: One field missing
- **WHEN** any single hero field is empty
- **THEN** the fallback is shown without any hero content

#### Scenario: Wrong number of trust points
- **WHEN** fewer or more than three trust snippets are selected
- **THEN** the fallback is shown

#### Scenario: Reference not published
- **WHEN** a selected snippet or button page is not published
- **THEN** the live page shows the fallback and no broken link

### Requirement: Fallback is the full width image
The fallback SHALL show the excerpt image in full width with the uncropped format `excerpt-full` and keep the current caption and headings.

#### Scenario: Existing page without hero content
- **WHEN** an existing page is opened after the release
- **THEN** it shows the full width image and the first text block headline remains the H1

#### Scenario: Legacy or orphaned data
- **WHEN** a stored block contains the legacy `headline` or old `items` data
- **THEN** the fallback is shown and none of this data is output

#### Scenario: No excerpt image
- **WHEN** the page has no excerpt image
- **THEN** the block outputs neither a hero nor an empty image element

### Requirement: Image formats
The system SHALL provide `excerpt-hero` with 928 x 696 px, `excerpt-hero-mobile` with 780 x 390 px and `excerpt-full` with 1408 px width and automatic height.

#### Scenario: Formats available
- **WHEN** `sulu_media_format_list` is called
- **THEN** the result contains all three formats with these sizes

### Requirement: Global trust and why snippets
Trust points and "Warum wir" lines SHALL be global snippets. Pages SHALL only select them. The `proof` field MUST NOT be rendered.

#### Scenario: Global change
- **WHEN** a trust snippet label is changed and published
- **THEN** every active hero using it shows the new label

### Requirement: MCP exposes the hero schema
`sulu_get_context` SHALL list all hero fields of `excerpt-image` and the snippet types `hero_trust` and `hero_why`, including field types and the allowed icon keys.

#### Scenario: Schema is discoverable
- **WHEN** a client calls `sulu_get_context` with locale `de`
- **THEN** it can fill every hero field without guessing a name, type or icon key

### Requirement: MCP reads and writes hero fields
The MCP SHALL read and write every hero field through the existing block tools. Values MUST be returned as they were written, including umlauts and the order of trust points.

#### Scenario: Write and read back
- **WHEN** a client writes all hero fields with `sulu_block_update` and reads them with `sulu_block_list`
- **THEN** all values, references and their order are identical

#### Scenario: Partial update
- **WHEN** a client updates only `heroUse`
- **THEN** all other fields of the block stay unchanged

#### Scenario: Clear a field
- **WHEN** a client sets `heroHeadline` to an empty value and the page is published
- **THEN** the page shows the fallback

#### Scenario: New block
- **WHEN** a client adds an `excerpt-image` block with all hero fields through `sulu_block_add`
- **THEN** the preview shows the hero

### Requirement: MCP maintains the global snippets
The MCP SHALL create, read and update `hero_trust` and `hero_why` snippets with the existing snippet tools.

#### Scenario: Create a trust snippet
- **WHEN** a client creates a `hero_trust` snippet with label and icon key
- **THEN** its UUID can be used in `heroTrust`

### Requirement: MCP writes stay drafts
Changes through the MCP SHALL stay drafts until they are explicitly published.

#### Scenario: Draft change
- **WHEN** a client completes the hero fields without publishing
- **THEN** the preview shows the hero and the live page still shows the fallback
