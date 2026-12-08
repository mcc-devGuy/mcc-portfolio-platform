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

## 3. Language support — English and German
**Confirmed product decision:** English and German are both required from the first product release.

- Locales: English (`en`) and German (`de`).
- First-visit language selection: detect the browser's preferred language. If German is preferred, start in German; if English is preferred, start in English. For unsupported browser languages, fall back to English.
- A previously saved explicit visitor choice takes precedence over browser detection on subsequent visits.
- Provide a visible DE / EN switcher in the global header, matching the corporate screenshot.
- Switching language should keep the visitor on the equivalent page, product or assessment step where a translation exists.
- Persist an explicit language choice in a privacy-conscious cookie or account preference; no account should be required merely to remember the choice.
- Use locale-aware formatting for dates, numbers, currency and pluralisation.
- Use translated route labels and page metadata where practical, while keeping stable internal product identifiers.
- Never mix English and German within the same interface except for official names, technical terms or legal titles that should remain untranslated.
- Translate navigation, validation, errors, empty states, consent/privacy explanations, assessment questions, answer choices, results, action plans, report templates, emails and system notifications.
- Product/legal content must be reviewed in both languages; machine translation alone is not sufficient for legal explanations.
- Keep translation strings separate from business rules and content records. Do not duplicate assessment logic by language.
- Do not silently show untranslated legal or product content. If a translation is not reviewed and ready, clearly mark that content unavailable in the selected language.

Suggested locale organisation:
- framework language files for shared interface strings;
- product-specific translation catalogues for questions and guidance;
- versioned bilingual content records for legal obligations and sources.

## 4. Appearance modes — Light, Dark and Auto/System
**Confirmed product decision:** first-visit appearance defaults to Auto/System.

The application provides three selectable modes:
1. Light — always use the light theme.
2. Dark — always use the dark theme.
3. Auto/System — follow the operating system's preferred colour scheme.

Requirements:
- Add a compact theme control in the global header or user menu, with clear labels/icons and accessible names.
- The selected mode is a preference, not the current resolved theme. Auto remains selected while the interface follows system light/dark changes.
- Apply the theme before the page becomes visibly rendered where possible to avoid a flash of the wrong theme.
- Persist the selected mode in local storage or a preference cookie; account settings may synchronise it later.
- First-visit default: Auto/System.
- Use CSS custom properties/design tokens for backgrounds, text, borders, surfaces, links, focus rings, buttons and status colours.
- Ensure all components, forms, charts, dialogs, tables, reports and PDF outputs use the intended theme or have a clearly defined print theme.
- Respect system preference changes while Auto is selected. Explicit Light or Dark choices override the OS setting.
- Maintain accessible contrast and visible focus indicators in both themes.
- Avoid using colour alone to communicate status.

## 5. Application header
Desktop:
- McCarney mark/wordmark links to the corporate website.
- Primary links: Overview, Products, How it works, Resources.
- Optional account entry when account functionality is enabled.
- Language selector: DE / EN.
- Appearance selector: Light / Dark / Auto (System).
- Primary action: Start an assessment.

Mobile:
- compact logo;
- accessible menu toggle;
- language and appearance controls remain discoverable without overcrowding the header;
- clear focus and expanded states;
- menu closes after navigation;
- no hover-only functionality.

## 6. Product navigation
Initial visible products:
- FristenPilot
- E-Rechnung
- NIS2

Future products should appear only when their landing page and user journey are ready. Clearly mark planned products as forthcoming only if there is a useful public roadmap.

## 7. Page shell
- Breadcrumb (where useful).
- Product title and concise purpose statement.
- Clear primary action.
- Main content area.
- Contextual help and source/limitations area.
- Footer with links to McCarney corporate site, contact, Impressum, Datenschutz, terms and accessibility information as applicable.

## 8. Assessment experience
- One focused question per screen or a small coherent group.
- Progress indicator and clear step names.
- Plain-language explanation of why the information is requested.
- Back and continue controls.
- Validation messages adjacent to the relevant field.
- No account requirement unless save/resume functionality is necessary.
- Results show outcome, rationale, confidence/limitations, sources and next steps.
- Questions, validation, progress labels, help text and result explanations are available in both English and German.

## 9. Accessibility and responsive behaviour
- Semantic HTML and heading hierarchy.
- Keyboard-operable navigation and forms.
- Visible focus indicators.
- Explicit labels and accessible error messages.
- Contrast meeting WCAG 2.2 AA target where applicable in both themes.
- Responsive desktop, tablet and mobile layouts.
- Reduced-motion preference respected.
- Language and theme controls expose accessible names and current selection/state.

## 10. Assets and implementation
Prefer supplied McCarney logo and approved image assets. Do not hotlink fragile images from the corporate website. Store optimised local copies with appropriate rights. Reuse the corporate site's verified CSS tokens only after source inspection.

## 11. Acceptance criteria
- Header and footer are consistent across application routes.
- Navigation works with keyboard, touch and pointer.
- Product navigation reflects actual release status.
- Layout is usable at mobile widths.
- Primary and secondary actions are visually distinct.
- Assessment controls have clear labels, validation and progress.
- English and German are complete across the released user journeys.
- First visit uses browser-language detection with English fallback for unsupported languages; a saved explicit choice takes precedence.
- Language switching preserves equivalent page context where translations exist.
- First visit uses Auto/System theme.
- Auto responds to OS preference changes; explicit Light/Dark override them.
- Language and theme preferences persist between visits without requiring registration.
- No placeholder links or nonfunctional controls are presented as live features.
