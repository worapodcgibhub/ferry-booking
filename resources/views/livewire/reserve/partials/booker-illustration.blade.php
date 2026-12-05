{{-- ภาพประกอบหน้าย่อย 6/6: เรือแล่นจากท่าไปเกาะ (วาดเองด้วย SVG ใช้ค่าสีเดียวกับ token ของธีม CI) เรือโคลงเบาๆ เฉพาะเมื่อผู้ใช้ไม่ได้ปิดการเคลื่อนไหว --}}
<figure data-illustration="booker-ready" class="mx-auto w-full max-w-[320px]">
    <style>
        @media (prefers-reduced-motion: no-preference) {
            [data-illustration="booker-ready"] .boat { animation: booker-bob 3.2s ease-in-out infinite; transform-origin: 120px 132px; }
            @keyframes booker-bob { 0%, 100% { transform: translateY(0) rotate(0deg); } 50% { transform: translateY(-3px) rotate(-1.5deg); } }
        }
    </style>
    <svg viewBox="0 0 320 200" class="h-auto w-full" role="img" aria-labelledby="booker-ill-title">
        <title id="booker-ill-title">เรือกำลังแล่นไปยังเกาะที่มีต้นมะพร้าว</title>
        {{-- ท้องฟ้าและทะเล --}}
        <rect x="0" y="0" width="320" height="200" rx="20" fill="#e8f9fb"/>
        <circle cx="262" cy="46" r="20" fill="#f4720c" opacity=".9"/>
        <circle cx="262" cy="46" r="30" fill="#f4720c" opacity=".15"/>
        <path d="M44 52c6-6 14-6 20 0M70 40c5-5 11-5 16 0" fill="none" stroke="#14193a" stroke-width="2" stroke-linecap="round" opacity=".35"/>
        <path d="M0 132h320v48a20 20 0 0 1-20 20H20A20 20 0 0 1 0 180z" fill="#b3ebf1"/>

        {{-- เกาะ ต้นมะพร้าว --}}
        <path d="M196 134c10-26 36-36 64-36s46 14 60 36z" fill="#f3dfae"/>
        <path d="M252 104c-2-18 0-34 8-50" fill="none" stroke="#9a6b3f" stroke-width="5" stroke-linecap="round"/>
        <g fill="#0c9474">
            <path d="M260 54c-14-8-30-6-40 4 14-2 26 0 40-4z"/>
            <path d="M260 54c-6-14-20-20-34-18 12 4 22 10 34 18z"/>
            <path d="M260 54c10-12 26-14 38-8-14 0-26 2-38 8z"/>
            <path d="M260 54c14-2 28 6 32 20-10-10-20-14-32-20z"/>
        </g>
        <circle cx="257" cy="58" r="3.5" fill="#7a4f2a"/>
        <circle cx="263" cy="59" r="3.5" fill="#7a4f2a"/>

        {{-- ร่องน้ำจากท่า: เส้นประบอกเส้นทางที่เลือกไว้ --}}
        <path d="M18 150c30-8 52-4 72-10" fill="none" stroke="#0474cc" stroke-width="2.5" stroke-dasharray="2 7" stroke-linecap="round"/>

        {{-- เรือ --}}
        <g class="boat">
            <path d="M84 132h82l-12 18H98z" fill="#14193a"/>
            <path d="M84 132h82l-3 5H87z" fill="#f4720c"/>
            <rect x="100" y="110" width="50" height="22" rx="5" fill="#0558c8"/>
            <rect x="106" y="116" width="9" height="8" rx="2" fill="#fff"/>
            <rect x="120" y="116" width="9" height="8" rx="2" fill="#fff"/>
            <rect x="134" y="116" width="9" height="8" rx="2" fill="#fff"/>
            <rect x="112" y="100" width="22" height="10" rx="3" fill="#fff" stroke="#0558c8" stroke-width="2"/>
            <path d="M139 100v-12l12 8z" fill="#f4720c"/>
            <path d="M139 100V86" stroke="#14193a" stroke-width="2" stroke-linecap="round"/>
        </g>

        {{-- คลื่น --}}
        <path d="M0 158c16 0 16-8 32-8s16 8 32 8 16-8 32-8 16 8 32 8 16-8 32-8 16 8 32 8 16-8 32-8 16 8 32 8 16-8 32-8 16 8 32 8" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" opacity=".8"/>
        <path d="M20 180c12 0 12-6 24-6s12 6 24 6M220 176c12 0 12-6 24-6s12 6 24 6" fill="none" stroke="#0474cc" stroke-width="2" stroke-linecap="round" opacity=".35"/>
    </svg>
</figure>
