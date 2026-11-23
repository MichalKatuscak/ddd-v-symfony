<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\I18n\Locale;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Jazyk podle prefixu cesty ještě před routováním. Routy jazyk nastaví samy
 * (`_locale`), ale neexistující /en/… žádnou routu nemá – bez tohohle by
 * se anglickému čtenáři vykreslila česká 404.
 */
final class PathLocaleSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        // RouterListener má prioritu 32 – tohle musí běžet dřív.
        return [KernelEvents::REQUEST => ['onRequest', 40]];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $locale  = Locale::fromPath($request->getPathInfo());
        if ($locale !== Locale::DEFAULT) {
            $request->setLocale($locale);
            $request->attributes->set('_locale', $locale);
        }
    }
}
