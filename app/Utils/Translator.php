<?php

declare(strict_types=1);

namespace App\Utils;

use flight\Session;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class Translator extends AbstractExtension
{
    private \stdClass $catalogue;
    private string $locale = 'fr';
    private ?int $userId = null;
    private ?string $userLocale = null;

    public function __construct(private ?Profile $profiles = null, private ?Session $session = null)
    {
        $json = file_get_contents(__DIR__ . '/translations.en.json');
        $catalogue = json_decode($json === false ? '{}' : $json);
        $this->catalogue = $catalogue instanceof \stdClass ? $catalogue : new \stdClass();
    }

    public function language(): string
    {
        if ($this->session !== null && $this->profiles !== null) {
            $user = $this->session->get('utilisateur');
            if (is_array($user) && (int) ($user['id'] ?? 0) > 0) {
                $id = (int) $user['id'];
                if ($this->userId !== $id || $this->userLocale === null) {
                    $this->userId = $id;
                    $this->userLocale = $this->profiles->get($id)['langue'] === 'en' ? 'en' : 'fr';
                }
                return $this->userLocale;
            }
        }
        return $this->locale;
    }

    public function setLanguage(string $locale): void
    {
        $this->locale = $locale === 'en' ? 'en' : 'fr';
    }

    public function text(string $message): string
    {
        if ($this->language() !== 'en') {
            return $message;
        }
        if (preg_match('/^Statut modifié : (Ouvert|En cours|Résolu) vers (Ouvert|En cours|Résolu)$/u', $message, $matches)) {
            return 'Status changed: ' . $this->text($matches[1]) . ' to ' . $this->text($matches[2]);
        }
        if (preg_match('/^Informations modifiées : ((?<champ>titre|description|catégorie|priorité|id_client|id_commande)(?:, (?&champ))*)\.$/u', $message, $matches)) {
            $champs = array_map(fn (string $champ): string => match ($champ) {
                'id_client' => 'customer',
                'id_commande' => 'order',
                default => $this->text($champ),
            }, explode(', ', $matches[1]));
            return 'Updated information: ' . implode(', ', $champs) . '.';
        }
        $translated = $this->catalogue->{$message} ?? $message;
        return is_string($translated) ? $translated : $message;
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('t', [$this, 'text'])];
    }
}
