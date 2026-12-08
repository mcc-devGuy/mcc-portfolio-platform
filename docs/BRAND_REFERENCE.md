# McCarney Website Reference — Visual Review

**Source:** User-supplied desktop screenshot of the McCarney Consulting homepage  
**Review date:** 8 December 2026  
**Purpose:** Translate the existing corporate website's visible design into reusable application-shell requirements.

## 1. What the screenshot establishes

The screenshot shows a restrained corporate design with a compact navigation bar, a wide photographic carousel, and a dark hero/content section.

### Header
- White/light full-width horizontal header.
- Small McCarney shield/wordmark positioned at the left of the centred navigation group.
- Compact, understated navigation labels.
- Visible navigation items: Services, Academy, Coaching, Investment, Resources, About and Contact.
- Small "Coming Soon" pills beside selected navigation items.
- DE and EN language controls, with the selected language shown as a dark filled circle.
- Bright blue rounded booking call-to-action at the far right.
- A thin vertical divider before the primary action area.

### Hero / carousel
- Wide, edge-to-edge photographic banner.
- Image is the dominant visual element, with a dark overlay for legibility.
- Small white text label and supporting descriptor at the lower-left.
- Circular previous/next controls at the left and right edges.
- Small pagination dots centred beneath the banner.
- The example slide reads "Strategy-first" with "Risk-based test strategies".

### Main content
- Near-black full-width background.
- Generous vertical spacing and a centred content column.
- Small muted eyebrow/location line.
- Large, bold, two-line headline:
  - First line in white.
  - Second line in muted grey.
- Supporting paragraph in muted grey with a restrained line length.
- Primary blue pill-shaped action and secondary dark/transparent outlined action.
- Compact metadata below the actions, with bold labels and subdued supporting text.
- Small pill-shaped credential/status labels.

## 2. Application visual direction

The product platform should feel like a McCarney digital product, not a separately branded template. Reuse the visible brand language while adapting it to task-oriented software.

### Visual principles
- Palette: white, near-black, neutral greys and the corporate blue visible in the screenshot.
- Typography: clean sans-serif; strong hierarchy; compact navigation; readable body copy.
- Buttons: rounded blue primary action; restrained outlined secondary action.
- Surfaces: subtle borders and neutral/dark panels; avoid excessive cards and shadows.
- Content: focused, centred page headings with clear next actions.
- Density: compact global navigation, generous content spacing and uncluttered forms.

Exact CSS colour values, font family, font weights, logo asset, spacing scale and responsive breakpoints have not been extracted from the original website source. Do not hard-code claims that these exact tokens have been verified. Obtain the actual stylesheet/logo asset before final brand matching.

## 3. Application navigation proposal

The application is a product workspace, so its navigation should not copy every corporate marketing link.

### Desktop header
- McCarney logo/wordmark — links to https://mc-carney.com/
- Overview
- Products
- How it works
- Resources
- Language control only for languages actually implemented
- Primary action: Start an assessment

### Product navigation
Initial active products:
- FristenPilot
- E-Rechnung
- NIS2

A future product should not appear as an active product until its user journey and content are ready. If a public roadmap is later introduced, forthcoming products must be clearly distinguished from available tools.

### Footer
- McCarney corporate website
- Contact
- Impressum
- Datenschutz
- Terms, where applicable
- Accessibility information, where applicable

Do not invent legal page URLs. Link to verified corporate pages once their exact routes are confirmed.

## 4. Product landing and assessment layout

### Product landing page
1. Breadcrumb, where useful.
2. Product title and concise purpose statement.
3. Short explanation of who the product is for.
4. Primary action to begin the assessment.
5. Explanation of how it works.
6. Scope, limitations and source methodology.
7. Related resources.

### Assessment page
1. Product identity and assessment title.
2. Progress indicator with step count.
3. One focused question or a small coherent group.
4. Plain-language explanation of why the information is requested.
5. Back and Continue controls.
6. Clear validation and error messages.
7. Privacy note where personal or business data is requested.

### Results page
1. Clear result summary.
2. Applicability or readiness outcome and its limitations.
3. Explanation/rationale.
4. Prioritised next actions.
5. Sources and review dates.
6. Report export only when implemented and tested.

## 5. Responsive and accessibility requirements

- Header collapses to an accessible mobile menu.
- Menu supports keyboard, touch and pointer.
- Focus states remain visible.
- No hover-only controls.
- Semantic landmarks and heading hierarchy.
- Explicit form labels and accessible validation messages.
- Responsive desktop, tablet and mobile layouts.
- Respect reduced-motion preferences.
- Target WCAG 2.2 AA contrast and interaction requirements where applicable.

## 6. Implementation guardrails

- Use supplied approved McCarney logo assets where available.
- Do not hotlink fragile images from the corporate website.
- Do not copy the corporate homepage carousel into the assessment application; use task-focused product pages instead.
- Keep common header/footer components shared across application routes.
- Do not display inactive controls or placeholder links as if they work.
- Preserve the existing website and Academy without changes.
