<?php

declare(strict_types=1);

use App\Mail\Lead\NewLeadMail;
use App\Models\Lead;

describe('NewLeadMail', function (): void {
    describe('content', function (): void {
        it('should show where the visitor came from, wrapped inside its box', function (): void {
            $url = 'https://example.test/contacto/'.str_repeat('a1b2', 32);
            $lead = Lead::factory()->create(['source_url' => $url]);

            $html = (new NewLeadMail($lead))->assertSeeInText($url)->render();

            expect($html)->toMatch('/<span class="break-all"[^>]*word-break: break-all[^>]*>'.preg_quote($url, '/').'<\/span>/');
        });

        it('should show each contact detail on its own line', function (?string $phone, array $lines): void {
            $lead = Lead::factory()->create([
                'name' => 'Marta Ejemplo',
                'email' => 'marta@example.test',
                'phone' => $phone,
            ]);

            preg_match_all('/<li[^>]*>(.*?)<\/li>/s', (new NewLeadMail($lead))->render(), $items);

            expect(array_map(fn (string $item): string => trim(strip_tags($item)), $items[1]))->toBe($lines);
        })->with([
            'with phone' => ['600 000 000', ['Nombre: Marta Ejemplo', 'Email: marta@example.test', 'Teléfono: 600 000 000']],
            'without phone' => [null, ['Nombre: Marta Ejemplo', 'Email: marta@example.test']],
        ]);

        it('should not let a link be cut in the middle of a word', function (): void {
            $html = (new NewLeadMail(Lead::factory()->create()))->render();

            preg_match_all('/<a [^>]*style="([^"]*)"/', $html, $links);

            expect($links[1])->not->toBeEmpty()->each->not->toContain('break-all');
        });
    });
});
