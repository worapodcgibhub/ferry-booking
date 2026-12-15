<?php

use App\Livewire\Home;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

// H2b: ส่วน "ข่าวสารและบทความ" (#ports) = การ์ดบทความ 3 ใบ (ข้อมูลคงที่ คลิกไม่ได้) · บล็อก "จุดขึ้นเรือ" (#port-locations) เอาออกจากหน้าแรกแล้ว

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('public');
    $this->seed(DatabaseSeeder::class);
});

/** ตัด HTML ของ element ที่เปิดด้วย $open จนถึงแท็กปิด $close ตัวแรกหลังจากนั้น */
function haSlice(string $html, string $open, string $close): string
{
    $a = strpos($html, $open);
    expect($a)->not->toBeFalse();

    return substr($html, $a, strpos($html, $close, $a) + strlen($close) - $a);
}

/** @return list<string> HTML ของการ์ดบทความแต่ละใบ */
function haCards(string $html): array
{
    preg_match_all('#<article\b[^>]*data-article-card[^>]*>.*?</article>#su', $html, $m);

    return $m[0];
}

it('การ์ดบทความ 3 ใบตามชื่อ · แต่ละใบมี <img> alt ไม่ว่าง · ไม่มี <a> และไม่มี href="#"', function () {
    $cards = haCards($this->get('/')->assertOk()->getContent());

    expect($cards)->toHaveCount(3);
    foreach (['ท่าเรือแหลมศอก', 'เตรียมตัวก่อนขึ้นเรือ', 'เที่ยวเกาะกูด / เกาะหมาก'] as $i => $title) {
        $card = $cards[$i];
        expect($card)->toContain('<h3 class="text-lg font-extrabold">'.$title.'</h3>')
            ->toMatch('/<img\b[^>]*\balt="[^"]+"[^>]*>/')
            ->not->toMatch('/<img\b[^>]*\balt=""/')
            ->not->toContain('<a ')->not->toContain('href=')
            ->not->toContain('cursor-pointer')->not->toContain('hover:');
    }
});

it('เมนู "ข่าวสารและบทความ" ชี้ route(home)#ports และ #ports ห่อการ์ดบทความทั้ง 3 ใบ', function () {
    $html = $this->get('/')->assertOk()->getContent();

    $nav = haSlice($html, '<nav id="site-nav"', '</nav>');
    expect($nav)->toContain('<a href="'.route('home').'#ports"')
        ->toMatch('#<a href="'.preg_quote(route('home').'#ports', '#').'"[^>]*>ข่าวสารและบทความ</a>#u')
        ->and(substr_count($html, 'id="ports"'))->toBe(1);

    $ports = haSlice($html, '<section id="ports"', '</section>');
    expect($ports)->toContain('<h2 class="mb-3 text-2xl font-extrabold">ข่าวสารและบทความ</h2>')
        ->and(haCards($ports))->toHaveCount(3)
        ->and(haCards($html))->toHaveCount(3);
});

it('หน้าแรกไม่มีบล็อก "จุดขึ้นเรือ" (#port-locations) และการ์ดข้อมูลท่าเรือแล้ว ทุกเกาะ · การ์ดบทความ 3 ใบยังอยู่ครบ', function (string $slug) {
    $html = Livewire::test(Home::class)->call('selectIsland', $slug)->html();

    expect($html)->not->toContain('id="port-locations"')->not->toContain('จุดขึ้นเรือ')->not->toContain('ดูแผนที่')
        ->not->toContain('maps.google.com')
        ->and(haCards($html))->toHaveCount(3);
    foreach (['ท่าเรือแหลมศอก', 'เตรียมตัวก่อนขึ้นเรือ', 'เที่ยวเกาะกูด / เกาะหมาก'] as $i => $title) {
        expect(haCards($html)[$i])->toContain('<h3 class="text-lg font-extrabold">'.$title.'</h3>');
    }
})->with(['koh-kood', 'koh-mak']);

it('ไฟล์รูปบทความ 3 ไฟล์มีอยู่จริงใน public/images/articles เป็น JPEG 1200×800 และการ์ดอ้างถึงไฟล์เหล่านี้', function () {
    $html = $this->get('/')->assertOk()->getContent();

    foreach (['laemsok.jpg', 'prepare.jpg', 'trip.jpg'] as $f) {
        $path = public_path('images/articles/'.$f);
        expect(is_file($path))->toBeTrue();
        [$w, $h, , ] = $info = getimagesize($path);
        expect($info['mime'])->toBe('image/jpeg')->and([$w, $h])->toBe([1200, 800])
            ->and($html)->toContain('src="'.asset('images/articles/'.$f).'"');
    }
});

it('ข้อความในการ์ดบทความไม่มี "ตราด" และ "แหลมงอบ" และไม่มีลิงก์ไป /reserve', function () {
    $html = $this->get('/')->assertOk()->getContent();

    foreach (haCards($html) as $card) {
        expect($card)->not->toContain('ตราด')->not->toContain('แหลมงอบ')->not->toContain(route('reserve'));
    }
    expect(haSlice($html, '<section id="ports"', '</section>'))->not->toContain('href="'.route('reserve').'"');
});
