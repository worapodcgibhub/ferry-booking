<?php

// กล่องบัญชีสาธิตบนหน้า /login ต้องมีเฉพาะ APP_ENV=local ที่อื่นต้องไม่หลุดทั้งข้อความและค่าใน HTML

beforeEach(fn () => $this->withoutVite());

it('นอก local: หน้า /login ไม่มีกล่องบัญชีสาธิต ทั้งข้อความและค่าใน HTML', function (string $env) {
    app()->detectEnvironment(fn () => $env);

    $html = $this->get('/login')->assertOk()->assertSee('เข้าสู่ระบบหลังบ้าน')->getContent();

    expect($html)->not->toContain('สาธิต')
        ->not->toContain('demo.test')
        ->not->toContain('<b>password</b>')
        ->not->toMatch('/value="(password|[^"]*@demo[^"]*)"/');
})->with(['production', 'staging', 'testing']);

it('local: หน้า /login ยังบอกบัญชีสาธิตไว้ให้ใช้ในเครื่อง', function () {
    app()->detectEnvironment(fn () => 'local');

    $this->get('/login')->assertOk()->assertSee('บัญชีสาธิต')->assertSee('owner@demo.test')->assertSee('staff@demo.test');
});
