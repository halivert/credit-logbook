<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SecurityTxtTest extends TestCase
{
    #[Test]
    public function it_says_where_to_report_a_vulnerability(): void
    {
        config(['security.contact' => 'seguridad@example.com']);
        Carbon::setTestNow('2026-11-30 15:20:00');

        $response = $this->get('/.well-known/security.txt')->assertOk();

        $this->assertStringStartsWith('text/plain', $response->headers->get('Content-Type'));
        $this->assertSame(implode("\n", [
            'Contact: mailto:seguridad@example.com',
            'Expires: 2027-05-30T00:00:00Z',
            'Preferred-Languages: es, en',
            'Canonical: '.url('/.well-known/security.txt'),
        ])."\n", $response->getContent());
    }

    #[Test]
    public function a_contact_url_is_published_as_is(): void
    {
        config(['security.contact' => 'https://example.com/seguridad']);

        $this->get('/.well-known/security.txt')
            ->assertOk()
            ->assertSee('Contact: https://example.com/seguridad');
    }

    #[Test]
    public function without_a_contact_there_is_no_security_txt(): void
    {
        config(['security.contact' => null]);

        $this->get('/.well-known/security.txt')->assertNotFound();
    }
}
