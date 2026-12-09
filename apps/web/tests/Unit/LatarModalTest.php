<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Latar di balik modal Flux dan sidebar layar sempit harus cukup gelap agar fokus ke modal,
 * sama dengan dialog konfirmasi SINORA (bawaan Flux hanya hitam 10%).
 */
class LatarModalTest extends TestCase
{
    public function test_flux_modal_and_sidebar_backdrops_are_dimmed(): void
    {
        $css = (string) file_get_contents(__DIR__.'/../../resources/css/app.css');

        $this->assertMatchesRegularExpression(
            '/\[data-flux-modal\] > dialog::backdrop,\s*\[data-flux-sidebar-backdrop\]\s*\{\s*background-color: color-mix\(in oklab, var\(--color-zinc-950\) 55%, transparent\);/',
            $css,
        );
    }

    public function test_confirmation_dialog_uses_the_same_backdrop(): void
    {
        $blade = (string) file_get_contents(__DIR__.'/../../resources/views/components/dialog-konfirmasi.blade.php');

        $this->assertStringContainsString('backdrop:bg-zinc-950/55', $blade);
    }
}
