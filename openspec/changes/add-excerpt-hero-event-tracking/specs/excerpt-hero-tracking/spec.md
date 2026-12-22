## ADDED Requirements

### Requirement: Hero buttons send a Matomo event

The website SHALL send exactly one Matomo event for each click on a **Hero-Button**. The event category SHALL be `Excerpt Hero`. The event action SHALL consist of the button position (`primary` or `secondary`), a colon, a space and the visible button text.

#### Scenario: Primary button is clicked

- **WHEN** a visitor clicks the primary hero button with the text "Beratung ansehen"
- **THEN** one event with category `Excerpt Hero` and action `primary: Beratung ansehen` is sent

#### Scenario: Secondary button is clicked

- **WHEN** a visitor clicks the secondary hero button with the text "Zum Developer Workshop"
- **THEN** one event with category `Excerpt Hero` and action `secondary: Zum Developer Workshop` is sent

#### Scenario: Icon inside the button is clicked

- **WHEN** a visitor clicks the arrow icon inside the primary button
- **THEN** the same event is sent as for a click on the text
- **AND** the action does not contain the icon name `arrow_forward`

#### Scenario: Button is activated by keyboard

- **WHEN** a visitor focuses a hero button and presses Enter
- **THEN** the same event is sent as for a mouse click

### Requirement: Event contains the Quellseite

The event name SHALL be the URL path of the page on which the button was clicked, without domain, query string and hash.

#### Scenario: Click on a glossary page

- **WHEN** a visitor clicks a hero button on `/de/vibe-coding/vibe-coding-modele/opencode-open-source-coding-agent-vibe-coding`
- **THEN** the event name is `/de/vibe-coding/vibe-coding-modele/opencode-open-source-coding-agent-vibe-coding`

#### Scenario: Page was opened with campaign parameters

- **WHEN** a visitor opens a page with a query string and clicks a hero button
- **THEN** the event name contains the path only

### Requirement: Tracking works without editorial input

The tracking SHALL apply to every page that renders the hero. It MUST NOT require additional fields or settings in Sulu.

#### Scenario: New page gets a hero

- **WHEN** an editor publishes a page with a complete hero
- **THEN** clicks on both buttons are tracked without further configuration

#### Scenario: Page shows the fallback image

- **WHEN** a page renders the fallback image instead of the hero
- **THEN** the block contains no tracking attributes
- **AND** no `Excerpt Hero` event is sent

### Requirement: Tracking fires only on production

Hero events and the whole Matomo tracking SHALL initialize only when the page is served from `nevercodealone.de` and the URL path does not start with `/admin`.

#### Scenario: Stage or branch preview

- **WHEN** a page is opened on `nevercodealone.projects.nevercodealone.de` or on a branch preview host and a hero button is clicked
- **THEN** no event is sent and no page view is recorded

#### Scenario: Local ddev site

- **WHEN** a page is opened on a ddev site
- **THEN** no tracking request is sent

#### Scenario: Sulu admin preview

- **WHEN** an editor previews a page in the Sulu administration on `nevercodealone.de`
- **THEN** no tracking request is sent

#### Scenario: Consent on a non-production host

- **WHEN** klaro consent is given on a stage, preview or ddev host
- **THEN** the Matomo script is unblocked but sends nothing

### Requirement: Tracking does not affect navigation

The tracking MUST NOT block, delay or change the navigation of the hero links.

#### Scenario: Matomo is blocked

- **WHEN** the Matomo script is blocked or not reachable and a visitor clicks a hero button
- **THEN** the target page opens as usual
- **AND** no JavaScript error is thrown

#### Scenario: Other links on the page

- **WHEN** a visitor clicks a link outside the hero
- **THEN** no `Excerpt Hero` event is sent
