<?php

return [
    'required' => 'กรุณากรอก :attribute',
    'uploaded' => 'อัปโหลด:attributeไม่สำเร็จ กรุณาลองใหม่อีกครั้ง',
    'file' => ':attribute ต้องเป็นไฟล์',
    'image' => ':attribute ต้องเป็นไฟล์ภาพ',
    'mimes' => ':attribute ต้องเป็นไฟล์ชนิด: :values',
    'max' => [
        'file' => ':attribute ต้องมีขนาดไม่เกิน :max กิโลไบต์',
        'string' => ':attribute ต้องมีความยาวไม่เกิน :max ตัวอักษร',
        'numeric' => ':attribute ต้องไม่เกิน :max',
    ],
    'min' => [
        'string' => ':attribute ต้องมีอย่างน้อย :min ตัวอักษร',
        'numeric' => ':attribute ต้องไม่น้อยกว่า :min',
    ],
    'string' => ':attribute ต้องเป็นข้อความ',
    'in' => ':attribute ที่เลือกไม่ถูกต้อง',
    'regex' => 'รูปแบบ:attributeไม่ถูกต้อง',
    'email' => 'รูปแบบ:attributeไม่ถูกต้อง',
    'integer' => ':attribute ต้องเป็นจำนวนเต็ม',
    'date' => ':attribute ไม่ใช่วันที่ที่ถูกต้อง',
    'exists' => ':attribute ที่เลือกไม่ถูกต้อง',
    'unique' => ':attribute นี้ถูกใช้แล้ว',
    'different' => ':attribute ต้องไม่ซ้ำกับ :other',
    'url' => 'รูปแบบ:attributeไม่ถูกต้อง',
    'after_or_equal' => ':attribute ต้องเป็นวันที่ตั้งแต่ :date เป็นต้นไป',
    'before_or_equal' => ':attribute ต้องไม่เกิน :date',
    // ข้อความตอนไฟล์ใหญ่เกินที่ขั้นอัปโหลดของ Livewire (ฟิลด์ files.*) แสดงเป็น MB ตามเพดานใน config/ferry.php
    'custom' => [
        'files.*' => ['max' => 'ไฟล์ต้องมีขนาดไม่เกิน '.(config('ferry.slip_max_kb') / 1024).' MB'],
    ],
    'attributes' => [
        'slip' => 'สลิป', 'files.0' => 'ไฟล์', 'amount' => 'ยอดที่โอน', 'transferredAt' => 'เวลาที่โอน',
        'cover' => 'รูปปก', 'name' => 'ชื่อ', 'email' => 'อีเมล', 'password' => 'รหัสผ่าน', 'role' => 'บทบาท',
        'contactName' => 'ชื่อผู้จอง', 'contactPhone' => 'เบอร์โทรศัพท์', 'contactEmail' => 'อีเมล',
        'reference' => 'เลขอ้างอิงการจอง', 'contact' => 'เบอร์โทรหรืออีเมล',
        'originId' => 'ท่าเรือต้นทาง', 'destinationId' => 'ท่าเรือปลายทาง', 'islandId' => 'เกาะ', 'areaId' => 'พื้นที่', 'newArea' => 'ชื่อพื้นที่',
        'duration' => 'ระยะเวลาเดินทาง', 'childPrice' => 'ราคาเด็ก', 'routeId' => 'เส้นทาง', 'fromDate' => 'วันที่เริ่ม', 'toDate' => 'วันที่สิ้นสุด',
        'times' => 'เวลาออก', 'price' => 'ราคา', 'capacity' => 'โควตาที่นั่ง', 'provider' => 'ผู้ให้บริการ',
        'editDeparts' => 'เวลาออก', 'editPrice' => 'ราคา', 'editCapacity' => 'โควตาที่นั่ง', 'editStatus' => 'สถานะ',
        'boardingPoint' => 'จุดขึ้นเรือ', 'description' => 'คำอธิบาย', 'headline' => 'หัวข้อ', 'location' => 'ที่ตั้ง', 'mapUrl' => 'ลิงก์แผนที่',
        'slug' => 'ชื่อในลิงก์', 'sortOrder' => 'ลำดับ', 'note' => 'หมายเหตุ', 'passengers' => 'จำนวนผู้โดยสาร',
        'departDate' => 'วันเดินทาง', 'returnDate' => 'วันกลับ', 'tripType' => 'ประเภทการเดินทาง',
    ],
];
