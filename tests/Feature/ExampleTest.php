<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_guest_can_open_the_login_form(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_health_route_is_available(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_local_storage_requires_separate_signed_urls_for_reading_and_writing(): void
    {
        $disk = Storage::fake('local');
        $path = 'audit/signed.txt';
        $expires = now()->addMinute();
        $read = URL::temporarySignedRoute('storage.local', $expires, ['path' => $path], absolute: false);
        $write = URL::temporarySignedRoute('storage.local.upload', $expires, ['path' => $path, 'upload' => true], absolute: false);

        $this->get('/storage/'.$path)->assertForbidden();
        $this->put('/storage/'.$path)->assertForbidden();
        $disk->assertMissing($path);
        $this->get($read)->assertNotFound();
        $this->put($read)->assertForbidden();
        $this->call('PUT', $write, content: 'Berkas uji')->assertNoContent();
        $this->get($write)->assertForbidden();
        $this->assertSame('Berkas uji', $this->get($read)->assertOk()->streamedContent());
    }
}
