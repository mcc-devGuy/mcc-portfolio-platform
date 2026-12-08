# Common Layout and Navigation Specification

## 1. Visual reference
The supplied screenshot of mc-carney.com is the initial visual reference. It shows:
- a slim white/light header;
- compact black McCarney mark at the left of the centred navigation;
- small, restrained navigation typography;
- rounded language controls;
- a prominent blue rounded booking/action button;
- a wide photographic hero/banner;
- a black/dark main content area;
- centred white headline typography with muted grey supporting copy;
- blue primary action and outlined secondary action;
- restrained small metadata and pill-style labels.

The screenshot is a visual reference, not a substitute for inspecting the original source CSS or image assets. Exact font, colour values, logo asset, breakpoints and spacing tokens remain to be confirmed from the website source.

## 2. Design direction
Carry the corporate identity into the application without copying the corporate homepage's entire marketing layout:
- palette: white, near-black, muted greys and McCarney blue;
- clean sans-serif typography;
- compact, low-noise navigation;
- rounded primary buttons and subtle outlined secondary buttons;
- restrained borders and card surfaces;
- strong contrast and generous content spacing;
- responsive layouts, including narrow mobile screens.

Do not invent an exact brand hex value or font family until verified from the original CSS/assets.

## 3. Application header
Desktop:
- McCarney mark/wordmark links to the corporate website.
- Primary links: Overview, Products, How it works, Resources.
- Optional account entry when account functionality is enabled.
- Language selector only when translations are actually available.
- Primary action: Start an assessment.

Mobile:
- compact logo;
- accessible menu toggle;
- clear focus and expanded states;
- menu closes after navigation;
- no hover-only functionality.

## 4. Product navigation
Initial visible products:
- FristenPilot
- E-Rechnung
- NIS2

Future products should appear only when their landing page and user journey are ready. Clearly mark planned products as forthcoming only if there is a useful public roadmap.

## 5. Page shell
- Breadcrumb (where useful).
- Product title and concise purpose statement.
- Clear primary action.
- Main content area.
- Contextual help and source/limitations area.
- Footer with links to McCarney corporate site, contact, Impressum, Datenschutz, terms and accessibility information as applicable.

## 6. Assessment experience
- One focused question per screen or a small coherent group.
- Progress indicator and clear step names.
- Plain-language explanation of why information is requested.
- Back and continue controls.
- Validation messages adjacent to the relevant field.
- No account requirement unless save/resume functionality is necessary.
- Results show outcome, rationale, confidence/limitations, sources and next steps.

## 7. Accessibility and responsive behaviour
- Semantic HTML and heading hierarchy.
- Keyboard-operable navigation and forms.
- Visible focus indicators.
- Explicit labels and accessible error messages.
- Contrast meeting WCAG 2.2 AA target where applicable.
- Responsive desktop, tablet and mobile layouts.
- Reduced-motion preference respected.

## 8. Assets and implementation
Prefer supplied McCarney logo and approved image assets. Do not hotlink fragile images from the corporate website. Store optimised local copies with appropriate rights. Reuse the corporate site's verified CSS tokens only after source inspection.

## 9. Acceptance criteria
- Header and footer are consistent across application routes.
- Navigation works with keyboard, touch and pointer.
- Product navigation reflects actual release status.
- Layout is usable at mobile widths.
- Primary and secondary actions are visually distinct.
- Assessment controls have clear labels, validation and progress.
- No placeholder links or nonfunctional controls are presented as live features.
