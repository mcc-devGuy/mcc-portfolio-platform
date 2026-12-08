<?php

namespace App\Controllers;

use CodeIgniter\HTTP\RedirectResponse;

class Home extends BaseController
{
    private const LOCALES = ['en', 'de'];

    public function index(?string $locale = null): string|RedirectResponse
    {
        helper('url');
        if ($locale === null || $locale === '') {
            $saved = (string) $this->request->getCookie('mcc_locale');
            if (in_array($saved, self::LOCALES, true)) {
                $locale = $saved;
            } else {
                $accept = strtolower($this->request->getHeaderLine('Accept-Language'));
                $locale = preg_match('/(^|[,;\s])de([-,;\s]|$)/', $accept) === 1 ? 'de' : 'en';
            }

            return redirect()->to(site_url($locale));
        }

        if (! in_array($locale, self::LOCALES, true)) {
            return redirect()->to(site_url('en'));
        }

        $copy = $this->copy($locale);

        return view('pages/home', [
            'locale' => $locale,
            'copy'   => $copy,
            'title'  => $copy['title'],
        ]);
    }

    private function copy(string $locale): array
    {
        $content = [
            'en' => [
                'title' => 'Digital assurance for confident decisions.',
                'eyebrow' => 'McCarney Consulting · Quality · Security · Resilience',
                'intro' => 'Practical tools that help organisations understand obligations, assess readiness and decide what to do next.',
                'primary' => 'Explore products',
                'secondary' => 'How it works',
                'products' => 'Explore the platform',
                'products_intro' => 'Start with a focused assessment. Get a clear view of your current position and practical next steps.',
                'fristen' => 'FristenPilot',
                'fristen_desc' => 'Understand relevant obligations, important dates and the actions that need attention.',
                'invoice' => 'E-Invoicing readiness',
                'invoice_desc' => 'Review your processes and prepare for structured electronic invoicing.',
                'nis2' => 'NIS2 readiness',
                'nis2_desc' => 'Explore scope, governance and key areas of cybersecurity readiness.',
                'coming' => 'In preparation',
                'how' => 'A clearer next step, not another complicated system.',
                'how_desc' => 'Answer a few focused questions. Understand why they matter. Receive a structured overview with sources, limitations and recommended actions.',
                'footer' => 'A digital product initiative by McCarney Consulting GmbH.',
                'nav_home' => 'Overview',
                'nav_products' => 'Products',
                'nav_how' => 'How it works',
                'nav_company' => 'McCarney website',
                'theme' => 'Appearance',
                'language' => 'Language',
                'light' => 'Light',
                'dark' => 'Dark',
                'system' => 'Auto / System',
                'start' => 'Explore',
            ],
            'de' => [
                'title' => 'Digitale Assurance für sichere Entscheidungen.',
                'eyebrow' => 'McCarney Consulting · Qualität · Sicherheit · Resilienz',
                'intro' => 'Praxisnahe Werkzeuge, mit denen Unternehmen Pflichten verstehen, ihren Umsetzungsstand einschätzen und nächste Schritte ableiten können.',
                'primary' => 'Produkte entdecken',
                'secondary' => 'So funktioniert es',
                'products' => 'Die Plattform entdecken',
                'products_intro' => 'Starten Sie mit einer gezielten Einschätzung. Erhalten Sie einen klaren Überblick und konkrete nächste Schritte.',
                'fristen' => 'FristenPilot',
                'fristen_desc' => 'Relevante Pflichten, wichtige Termine und erforderliche Maßnahmen im Blick behalten.',
                'invoice' => 'E-Rechnung: Bereitschaft',
                'invoice_desc' => 'Prozesse prüfen und auf die strukturierte elektronische Rechnungsstellung vorbereiten.',
                'nis2' => 'NIS2: Bereitschaft',
                'nis2_desc' => 'Anwendungsbereich, Governance und zentrale Aspekte der Cybersicherheitsvorsorge einordnen.',
                'coming' => 'In Vorbereitung',
                'how' => 'Der nächste klare Schritt statt eines weiteren komplizierten Systems.',
                'how_desc' => 'Beantworten Sie einige gezielte Fragen. Verstehen Sie deren Bedeutung. Erhalten Sie eine strukturierte Übersicht mit Quellen, Grenzen und Handlungsempfehlungen.',
                'footer' => 'Eine digitale Produktinitiative der McCarney Consulting GmbH.',
                'nav_home' => 'Übersicht',
                'nav_products' => 'Produkte',
                'nav_how' => 'So funktioniert es',
                'nav_company' => 'McCarney Website',
                'theme' => 'Darstellung',
                'language' => 'Sprache',
                'light' => 'Hell',
                'dark' => 'Dunkel',
                'system' => 'Auto / System',
                'start' => 'Entdecken',
            ],
        ];

        return $content[$locale];
    }
}
