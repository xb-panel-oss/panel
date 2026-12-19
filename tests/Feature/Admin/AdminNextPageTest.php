<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 后台入口：/{secure_path} 是新版后台（SPA 外壳，按 Vite manifest 注入构建产物，
 * 并把后台路径等配置写进 window.settings，JSON 转义避免站点名称里的引号破坏脚本）；
 * 旧版后台在 /{secure_path}/legacy；过渡期的 /{secure_path}/next 跳转到新地址。
 */
class AdminNextPageTest extends TestCase
{
    use RefreshDatabase;

    private function securePath(): string
    {
        // 与 routes/web.php 注册路由时的取值方式一致
        return admin_setting('secure_path', admin_setting('frontend_admin_path', hash('crc32b', config('app.key'))));
    }

    public function test_next_admin_page_renders_shell_with_built_assets(): void
    {
        $path = $this->securePath();
        $response = $this->get('/' . $path);

        $response->assertOk();
        $response->assertSee('<div id="root">', false);
        $response->assertSee('"secure_path":' . json_encode($path), false);

        $manifest = json_decode(file_get_contents(public_path('assets/admin-next/.vite/manifest.json')), true);
        $entry = $manifest['index.html'];
        $response->assertSee('/assets/admin-next/' . $entry['file'], false);
        foreach ($entry['css'] ?? [] as $css) {
            $response->assertSee('/assets/admin-next/' . $css, false);
        }
    }

    public function test_legacy_admin_page_is_kept_with_link_back(): void
    {
        $path = $this->securePath();
        $response = $this->get('/' . $path . '/legacy');
        $response->assertOk();
        $response->assertSee('<div id="root"></div>', false);
        $response->assertSee('/assets/admin/', false);
        $response->assertSee('href="/' . $path . '"', false);
    }

    public function test_old_next_address_redirects_to_admin_root(): void
    {
        $path = $this->securePath();
        $this->get('/' . $path . '/next')->assertRedirect('/' . $path);
    }
}
