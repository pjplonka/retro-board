<?php

namespace App\Enums;

enum BoardTemplate: string
{
    case WentWellToImprove = 'went-well-to-improve';
    case StartStopContinue = 'start-stop-continue';
    case MadSadGlad = 'mad-sad-glad';
    case FourLs = 'four-ls';

    public function label(): string
    {
        return match ($this) {
            self::WentWellToImprove => 'Co poszło dobrze / Co poprawić',
            self::StartStopContinue => 'Start / Stop / Continue',
            self::MadSadGlad => 'Mad / Sad / Glad',
            self::FourLs => '4L (Liked / Learned / Lacked / Longed for)',
        };
    }

    /**
     * The zones a new board gets from this template.
     *
     * @return list<array{name: string, description: string, color: string}>
     */
    public function zones(): array
    {
        return match ($this) {
            self::WentWellToImprove => [
                ['name' => 'Co poszło dobrze', 'description' => 'Co działało i chcemy to utrzymać?', 'color' => 'green'],
                ['name' => 'Co poprawić', 'description' => 'Problemy, przeszkody i rzeczy do zmiany.', 'color' => 'pink'],
            ],
            self::StartStopContinue => [
                ['name' => 'Start', 'description' => 'Co powinniśmy zacząć robić?', 'color' => 'green'],
                ['name' => 'Stop', 'description' => 'Co powinniśmy przestać robić?', 'color' => 'pink'],
                ['name' => 'Continue', 'description' => 'Co działa i warto robić dalej?', 'color' => 'blue'],
            ],
            self::MadSadGlad => [
                ['name' => 'Mad', 'description' => 'Co nas złościło lub frustrowało?', 'color' => 'pink'],
                ['name' => 'Sad', 'description' => 'Co nas rozczarowało lub zasmuciło?', 'color' => 'blue'],
                ['name' => 'Glad', 'description' => 'Z czego się cieszymy?', 'color' => 'green'],
            ],
            self::FourLs => [
                ['name' => 'Liked', 'description' => 'Co nam się podobało? Co działało dobrze i warto to docenić.', 'color' => 'green'],
                ['name' => 'Learned', 'description' => 'Czego się nauczyliśmy? Nowe umiejętności, wnioski, odkrycia.', 'color' => 'blue'],
                ['name' => 'Lacked', 'description' => 'Czego nam brakowało? Narzędzi, informacji, czasu, wsparcia.', 'color' => 'pink'],
                ['name' => 'Longed for', 'description' => 'Czego byśmy chcieli? Co marzy nam się na kolejny sprint.', 'color' => 'yellow'],
            ],
        };
    }

    /**
     * @return list<array{value: string, label: string, zones: list<string>}>
     */
    public static function options(): array
    {
        return array_map(fn (self $template) => [
            'value' => $template->value,
            'label' => $template->label(),
            'zones' => array_column($template->zones(), 'name'),
        ], self::cases());
    }
}
