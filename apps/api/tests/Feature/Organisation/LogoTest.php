<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('brand');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->id = $this->ws->companyId('Ekasi iT Solutions');
    signInWeb($this->ws, (string) $this->ws->owner->email)->assertOk();
});

/** A real image file of the given type and size. */
function image(string $type, int $w = 800, int $h = 400, string $extraBytes = ''): UploadedFile
{
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, 37, 99, 235));
    ob_start();
    match ($type) {
        'png' => imagepng($img),
        'jpeg' => imagejpeg($img),
        'webp' => imagewebp($img),
    };
    $path = tempnam(sys_get_temp_dir(), 'logo');
    file_put_contents($path, ob_get_clean().$extraBytes);

    return new UploadedFile($path, "logo.{$type}", "image/{$type}", null, true);
}

function uploadLogo(UploadedFile $file): TestResponse
{
    $ws = test()->ws;

    return test()->withHeader('Origin', 'http://'.$ws->host())
        ->post($ws->url('companies/'.test()->id.'/logo'), ['logo' => $file], ['Accept' => 'application/json']);
}

it('stores a cleaned PNG at most 512 pixels wide under a content-hash name', function (string $type): void {
    $response = uploadLogo(image($type))->assertOk();

    $path = (string) parse_url((string) $response->json('data.logo_url'), PHP_URL_PATH);
    $file = collect(Storage::disk('brand')->allFiles())->sole();

    expect($file)->toMatch('#^'.$this->ws->group->id.'/'.$this->id.'/[0-9a-f]{64}\.png$#')
        ->and($path)->toEndWith($file);

    $size = getimagesizefromstring(Storage::disk('brand')->get($file));
    expect($size[2])->toBe(IMAGETYPE_PNG)->and($size[0])->toBe(512)->and($size[1])->toBe(256);
})->with(['png', 'jpeg', 'webp']);

it('drops anything hidden after the image data', function (): void {
    uploadLogo(image('png', 200, 200, '<?php system($_GET["c"]); ?>'))->assertOk();

    $stored = Storage::disk('brand')->get(collect(Storage::disk('brand')->allFiles())->sole());
    expect($stored)->not->toContain('<?php');
});

it('refuses SVG and files that only pretend to be images', function (UploadedFile $file): void {
    uploadLogo($file)->assertUnprocessable()->assertJsonStructure(['errors' => ['logo']]);

    expect(Storage::disk('brand')->allFiles())->toBe([]);
})->with([
    'svg' => fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
    'text named .png' => fn () => UploadedFile::fake()->createWithContent('logo.png', 'not an image at all'),
    'gif' => fn () => UploadedFile::fake()->image('logo.gif'),
]);

it('replaces the old logo and can remove it', function (): void {
    uploadLogo(image('png', 300, 300))->assertOk();
    uploadLogo(image('jpeg', 300, 100))->assertOk();
    expect(Storage::disk('brand')->allFiles())->toHaveCount(1);

    $this->withHeader('Origin', 'http://'.$this->ws->host())->deleteJson($this->ws->url("companies/{$this->id}/logo"))
        ->assertOk()->assertJsonPath('data.logo_url', null);
    expect(Storage::disk('brand')->allFiles())->toBe([]);
});

it('shows the logo on the company’s public sign-in details', function (): void {
    $url = uploadLogo(image('png'))->json('data.logo_url');

    $this->getJson('http://'.$this->ws->companyHost('Ekasi iT Solutions').'/api/v1/workspace')
        ->assertOk()->assertJsonPath('data.company.logo_url', $url)->assertJsonPath('data.company.name', 'Ekasi iT Solutions');
});
