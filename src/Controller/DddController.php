<?php

namespace App\Controller;

use App\Catalog\Chapters;
use App\I18n\Locale;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Úvod, rozcestníky a meta stránky.
 *
 * Stránky s anglickou verzí mají lokalizovanou routu (pole cest cs/en);
 * Symfony z ní udělá „název.cs“ a „název.en“ se společnou `_canonical_route`.
 * Anglický obsah leží v templates/en/<šablona>, sdílené UI texty
 * v translations/. Stránky jen s jednou cestou existují jen česky.
 */
class DddController extends AbstractController
{
    public function __construct(private readonly RequestStack $requestStack) {}

    #[Route(['cs' => '/', 'en' => '/en'], name: 'homepage')]
    public function index(): Response
    {
        return $this->page('ddd/index.html.twig', ['Architektura DDD v Symfony 8', 'DDD Architecture in Symfony 8'], [
            'chapters' => Chapters::all($this->locale()),
            'extras' => Chapters::extras($this->locale()),
        ]);
    }

    #[Route(['cs' => '/zaklady', 'en' => '/en/foundations'], name: 'hub_basics')]
    public function hubBasics(): Response
    {
        return $this->page('ddd/hub_basics.html.twig', ['Základy DDD – rozcestník', 'DDD Foundations and Strategy'], [
            'hub_chapters' => Chapters::byGroup('basics', $this->locale()),
        ]);
    }

    #[Route('/strategie', name: 'hub_strategic_redirect')]
    public function hubStrategicRedirect(): Response
    {
        return $this->redirectToRoute('hub_basics', [], 301);
    }

    #[Route(['cs' => '/takticke-vzory', 'en' => '/en/tactical-design'], name: 'hub_tactics')]
    public function hubTactics(): Response
    {
        return $this->page('ddd/hub_tactics.html.twig', ['Taktické modelování – rozcestník', 'Tactical Design'], [
            'hub_chapters' => Chapters::byGroup('tactics', $this->locale()),
        ]);
    }

    #[Route(['cs' => '/architektura', 'en' => '/en/architecture'], name: 'hub_architecture')]
    public function hubArchitecture(): Response
    {
        return $this->page('ddd/hub_architecture.html.twig', ['Architektura a implementace – rozcestník', 'Architecture and Implementation'], [
            'hub_chapters' => Chapters::byGroup('architecture', $this->locale()),
        ]);
    }

    #[Route(['cs' => '/vzory', 'en' => '/en/patterns'], name: 'hub_patterns')]
    public function hubPatterns(): Response
    {
        return $this->page('ddd/hub_patterns.html.twig', ['Pokročilé vzory a infrastruktura – rozcestník', 'Advanced Patterns and Infrastructure'], [
            'hub_chapters' => Chapters::byGroup('patterns', $this->locale()),
        ]);
    }

    #[Route(['cs' => '/praxe', 'en' => '/en/practice'], name: 'hub_practice')]
    public function hubPractice(): Response
    {
        return $this->page('ddd/hub_practice.html.twig', ['Praxe a provoz – rozcestník', 'Practice and Operations'], [
            'hub_chapters' => Chapters::byGroup('practice', $this->locale()),
        ]);
    }

    #[Route(['cs' => '/synteza', 'en' => '/en/synthesis'], name: 'hub_synthesis')]
    public function hubSynthesis(): Response
    {
        return $this->page('ddd/hub_synthesis.html.twig', ['Syntéza – rozcestník', 'Synthesis'], [
            'hub_chapters' => Chapters::byGroup('synthesis', $this->locale()),
        ]);
    }

    #[Route(['cs' => '/reference', 'en' => '/en/reference'], name: 'hub_reference')]
    public function hubReference(): Response
    {
        return $this->page('ddd/hub_reference.html.twig', ['Reference DDD – rozcestník', 'DDD Reference'], [
            'hub_chapters' => [],
            'extras' => Chapters::extras($this->locale()),
        ]);
    }

    #[Route('/horizontalni-vs-vertikalni', name: 'horizontal_vs_vertical_redirect')]
    public function horizontalVsVerticalRedirect(): Response
    {
        return $this->redirectToRoute('architectural_styles', [], 301);
    }

    #[Route('/vertikalni-slice', name: 'vertical_slice_redirect')]
    public function verticalSliceRedirect(): Response
    {
        return $this->redirectToRoute('architectural_styles', [], 301);
    }

    #[Route(['cs' => '/zdroje', 'en' => '/en/resources'], name: 'resources')]
    public function resources(): Response
    {
        return $this->page('ddd/resources.html.twig', ['Zdroje a další četba', 'Resources and Further Reading']);
    }

    #[Route(['cs' => '/security-policy', 'en' => '/en/security-policy'], name: 'security_policy')]
    public function securityPolicy(): Response
    {
        return $this->page('ddd/security_policy.html.twig', ['Bezpečnostní zásady', 'Security Policy']);
    }

    #[Route(['cs' => '/glosar', 'en' => '/en/glossary'], name: 'glossary')]
    public function glossary(): Response
    {
        return $this->page('ddd/glossary.html.twig', ['Glosář DDD terminologie', 'DDD Glossary']);
    }

    #[Route(['cs' => '/o-autorovi', 'en' => '/en/about'], name: 'about')]
    public function about(): Response
    {
        return $this->page('ddd/about.html.twig', ['O autorovi', 'About the Author']);
    }

    #[Route(['cs' => '/cheat-sheet', 'en' => '/en/cheat-sheet'], name: 'cheat_sheet')]
    public function cheatSheet(): Response
    {
        return $this->page('ddd/cheat_sheet.html.twig', ['DDD Cheat Sheet', 'DDD Cheat Sheet']);
    }

    private function locale(): string
    {
        return Locale::normalize($this->requestStack->getCurrentRequest()?->getLocale());
    }

    /**
     * Vykreslí šablonu v jazyce požadavku: anglická verze je templates/en/<šablona>.
     *
     * @param array{0:string, 1:string} $titles [česky, anglicky]
     */
    private function page(string $template, array $titles, array $params = []): Response
    {
        $en = $this->locale() === Locale::EN;

        return $this->render($en ? 'en/' . $template : $template, ['title' => $titles[$en ? 1 : 0]] + $params);
    }
}
