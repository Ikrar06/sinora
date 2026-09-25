<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Baris Bahasa Validasi
    |--------------------------------------------------------------------------
    |
    | Baris berikut berisi pesan galat bawaan yang dipakai oleh kelas
    | Validator. Sebagian aturan memiliki beberapa versi seperti aturan
    | ukuran. Sesuaikan pesan-pesan ini sesuai kebutuhan.
    |
    */

    'accepted' => 'Kolom :attribute wajib disetujui.',
    'accepted_if' => 'Kolom :attribute wajib disetujui apabila :other bernilai :value.',
    'active_url' => 'Kolom :attribute wajib berupa URL yang sah.',
    'after' => 'Kolom :attribute wajib berupa tanggal setelah :date.',
    'after_or_equal' => 'Kolom :attribute wajib berupa tanggal setelah atau sama dengan :date.',
    'alpha' => 'Kolom :attribute hanya boleh berisi huruf.',
    'alpha_dash' => 'Kolom :attribute hanya boleh berisi huruf, angka, tanda hubung, dan garis bawah.',
    'alpha_num' => 'Kolom :attribute hanya boleh berisi huruf dan angka.',
    'any_of' => 'Kolom :attribute tidak sah.',
    'array' => 'Kolom :attribute wajib berupa larik (array).',
    'array_keys' => 'Kolom :attribute hanya boleh berisi kunci berikut: :values.',
    'ascii' => 'Kolom :attribute hanya boleh berisi karakter alfanumerik dan simbol satu-byte.',
    'base64' => 'Kolom :attribute wajib berupa teks Base64 yang sah.',
    'before' => 'Kolom :attribute wajib berupa tanggal sebelum :date.',
    'before_or_equal' => 'Kolom :attribute wajib berupa tanggal sebelum atau sama dengan :date.',
    'between' => [
        'array' => 'Kolom :attribute wajib memiliki antara :min dan :max butir.',
        'file' => 'Kolom :attribute wajib berukuran antara :min dan :max kilobyte.',
        'numeric' => 'Kolom :attribute wajib bernilai antara :min dan :max.',
        'string' => 'Kolom :attribute wajib berjumlah antara :min dan :max karakter.',
    ],
    'boolean' => 'Kolom :attribute wajib bernilai benar atau salah.',
    'can' => 'Kolom :attribute berisi nilai yang tidak diizinkan.',
    'confirmed' => 'Konfirmasi kolom :attribute tidak cocok.',
    'contains' => 'Kolom :attribute kehilangan nilai yang wajib diisi.',
    'current_password' => 'Kata sandi salah.',
    'date' => 'Kolom :attribute wajib berupa tanggal yang sah.',
    'date_equals' => 'Kolom :attribute wajib berupa tanggal yang sama dengan :date.',
    'date_format' => 'Kolom :attribute wajib sesuai format :format.',
    'decimal' => 'Kolom :attribute wajib memiliki :decimal angka desimal.',
    'declined' => 'Kolom :attribute wajib ditolak.',
    'declined_if' => 'Kolom :attribute wajib ditolak apabila :other bernilai :value.',
    'different' => 'Kolom :attribute dan :other wajib berbeda.',
    'digits' => 'Kolom :attribute wajib :digits digit.',
    'digits_between' => 'Kolom :attribute wajib antara :min dan :max digit.',
    'dimensions' => 'Kolom :attribute memiliki dimensi gambar yang tidak sah.',
    'distinct' => 'Kolom :attribute memiliki nilai yang duplikat.',
    'doesnt_contain' => 'Kolom :attribute tidak boleh berisi salah satu dari berikut: :values.',
    'doesnt_end_with' => 'Kolom :attribute tidak boleh diakhiri dengan salah satu dari berikut: :values.',
    'doesnt_start_with' => 'Kolom :attribute tidak boleh diawali dengan salah satu dari berikut: :values.',
    'email' => 'Kolom :attribute wajib berupa alamat email yang sah.',
    'encoding' => 'Kolom :attribute wajib memakai enkode :encoding.',
    'ends_with' => 'Kolom :attribute wajib diakhiri dengan salah satu dari berikut: :values.',
    'enum' => ':attribute yang dipilih tidak sah.',
    'exists' => ':attribute yang dipilih tidak sah.',
    'extensions' => 'Kolom :attribute wajib memiliki salah satu ekstensi berikut: :values.',
    'file' => 'Kolom :attribute wajib berupa berkas.',
    'filled' => 'Kolom :attribute wajib diisi.',
    'gt' => [
        'array' => 'Kolom :attribute wajib memiliki lebih dari :value butir.',
        'file' => 'Kolom :attribute wajib lebih besar dari :value kilobyte.',
        'numeric' => 'Kolom :attribute wajib lebih besar dari :value.',
        'string' => 'Kolom :attribute wajib lebih dari :value karakter.',
    ],
    'gte' => [
        'array' => 'Kolom :attribute wajib memiliki :value butir atau lebih.',
        'file' => 'Kolom :attribute wajib lebih besar atau sama dengan :value kilobyte.',
        'numeric' => 'Kolom :attribute wajib lebih besar atau sama dengan :value.',
        'string' => 'Kolom :attribute wajib lebih besar atau sama dengan :value karakter.',
    ],
    'hex_color' => 'Kolom :attribute wajib berupa warna heksadesimal yang sah.',
    'image' => 'Kolom :attribute wajib berupa gambar.',
    'in' => ':attribute yang dipilih tidak sah.',
    'in_array' => 'Kolom :attribute wajib ada di :other.',
    'in_array_keys' => 'Kolom :attribute wajib berisi setidaknya satu dari kunci berikut: :values.',
    'integer' => 'Kolom :attribute wajib berupa bilangan bulat.',
    'ip' => 'Kolom :attribute wajib berupa alamat IP yang sah.',
    'ipv4' => 'Kolom :attribute wajib berupa alamat IPv4 yang sah.',
    'ipv6' => 'Kolom :attribute wajib berupa alamat IPv6 yang sah.',
    'json' => 'Kolom :attribute wajib berupa teks JSON yang sah.',
    'list' => 'Kolom :attribute wajib berupa daftar (list).',
    'lowercase' => 'Kolom :attribute wajib huruf kecil.',
    'lt' => [
        'array' => 'Kolom :attribute wajib memiliki kurang dari :value butir.',
        'file' => 'Kolom :attribute wajib kurang dari :value kilobyte.',
        'numeric' => 'Kolom :attribute wajib kurang dari :value.',
        'string' => 'Kolom :attribute wajib kurang dari :value karakter.',
    ],
    'lte' => [
        'array' => 'Kolom :attribute tidak boleh memiliki lebih dari :value butir.',
        'file' => 'Kolom :attribute wajib kurang dari atau sama dengan :value kilobyte.',
        'numeric' => 'Kolom :attribute wajib kurang dari atau sama dengan :value.',
        'string' => 'Kolom :attribute wajib kurang dari atau sama dengan :value karakter.',
    ],
    'mac_address' => 'Kolom :attribute wajib berupa alamat MAC yang sah.',
    'max' => [
        'array' => 'Kolom :attribute tidak boleh memiliki lebih dari :max butir.',
        'file' => 'Kolom :attribute tidak boleh lebih besar dari :max kilobyte.',
        'numeric' => 'Kolom :attribute tidak boleh lebih besar dari :max.',
        'string' => 'Kolom :attribute tidak boleh lebih dari :max karakter.',
    ],
    'max_digits' => 'Kolom :attribute tidak boleh memiliki lebih dari :max digit.',
    'mimes' => 'Kolom :attribute wajib berupa berkas bertipe: :values.',
    'mimetypes' => 'Kolom :attribute wajib berupa berkas bertipe: :values.',
    'min' => [
        'array' => 'Kolom :attribute wajib memiliki setidaknya :min butir.',
        'file' => 'Kolom :attribute wajib berukuran setidaknya :min kilobyte.',
        'numeric' => 'Kolom :attribute wajib bernilai setidaknya :min.',
        'string' => 'Kolom :attribute wajib berjumlah setidaknya :min karakter.',
    ],
    'min_digits' => 'Kolom :attribute wajib memiliki setidaknya :min digit.',
    'missing' => 'Kolom :attribute wajib tidak ada.',
    'missing_if' => 'Kolom :attribute wajib tidak ada apabila :other bernilai :value.',
    'missing_unless' => 'Kolom :attribute wajib tidak ada kecuali :other bernilai :value.',
    'missing_with' => 'Kolom :attribute wajib tidak ada apabila :values ada.',
    'missing_with_all' => 'Kolom :attribute wajib tidak ada apabila :values semuanya ada.',
    'multiple_of' => 'Kolom :attribute wajib merupakan kelipatan dari :value.',
    'not_in' => ':attribute yang dipilih tidak sah.',
    'not_regex' => 'Format kolom :attribute tidak sah.',
    'numeric' => 'Kolom :attribute wajib berupa angka.',
    'password' => [
        'letters' => 'Kolom :attribute wajib berisi setidaknya satu huruf.',
        'mixed' => 'Kolom :attribute wajib berisi setidaknya satu huruf besar dan satu huruf kecil.',
        'numbers' => 'Kolom :attribute wajib berisi setidaknya satu angka.',
        'symbols' => 'Kolom :attribute wajib berisi setidaknya satu simbol.',
        'uncompromised' => ':attribute yang dimasukkan pernah muncul dalam kebocoran data. Silakan pilih :attribute lain.',
    ],
    'present' => 'Kolom :attribute wajib ada.',
    'present_if' => 'Kolom :attribute wajib ada apabila :other bernilai :value.',
    'present_unless' => 'Kolom :attribute wajib ada kecuali :other bernilai :value.',
    'present_with' => 'Kolom :attribute wajib ada apabila :values ada.',
    'present_with_all' => 'Kolom :attribute wajib ada apabila :values semuanya ada.',
    'prohibited' => 'Kolom :attribute dilarang diisi.',
    'prohibited_if' => 'Kolom :attribute dilarang diisi apabila :other bernilai :value.',
    'prohibited_if_accepted' => 'Kolom :attribute dilarang diisi apabila :other disetujui.',
    'prohibited_if_declined' => 'Kolom :attribute dilarang diisi apabila :other ditolak.',
    'prohibited_unless' => 'Kolom :attribute dilarang diisi kecuali :other ada di :values.',
    'prohibits' => 'Kolom :attribute melarang :other untuk diisi.',
    'regex' => 'Format kolom :attribute tidak sah.',
    'required' => 'Kolom :attribute wajib diisi.',
    'required_array_keys' => 'Kolom :attribute wajib berisi entri untuk: :values.',
    'required_if' => 'Kolom :attribute wajib diisi apabila :other bernilai :value.',
    'required_if_accepted' => 'Kolom :attribute wajib diisi apabila :other disetujui.',
    'required_if_declined' => 'Kolom :attribute wajib diisi apabila :other ditolak.',
    'required_unless' => 'Kolom :attribute wajib diisi kecuali :other ada di :values.',
    'required_with' => 'Kolom :attribute wajib diisi apabila :values ada.',
    'required_with_all' => 'Kolom :attribute wajib diisi apabila :values semuanya ada.',
    'required_without' => 'Kolom :attribute wajib diisi apabila :values tidak ada.',
    'required_without_all' => 'Kolom :attribute wajib diisi apabila tidak satu pun dari :values ada.',
    'same' => 'Kolom :attribute wajib sama dengan :other.',
    'size' => [
        'array' => 'Kolom :attribute wajib berisi :size butir.',
        'file' => 'Kolom :attribute wajib berukuran :size kilobyte.',
        'numeric' => 'Kolom :attribute wajib bernilai :size.',
        'string' => 'Kolom :attribute wajib berjumlah :size karakter.',
    ],
    'starts_with' => 'Kolom :attribute wajib diawali dengan salah satu dari berikut: :values.',
    'string' => 'Kolom :attribute wajib berupa teks.',
    'timezone' => 'Kolom :attribute wajib berupa zona waktu yang sah.',
    'unique' => ':attribute sudah dipakai.',
    'uploaded' => ':attribute gagal diunggah.',
    'uppercase' => 'Kolom :attribute wajib huruf besar.',
    'url' => 'Kolom :attribute wajib berupa URL yang sah.',
    'ulid' => 'Kolom :attribute wajib berupa ULID yang sah.',
    'uuid' => 'Kolom :attribute wajib berupa UUID yang sah.',

    /*
    |--------------------------------------------------------------------------
    | Baris Bahasa Validasi Khusus
    |--------------------------------------------------------------------------
    |
    | Tentukan pesan validasi khusus untuk atribut memakai konvensi
    | "nama-atribut.nama-aturan" agar mudah dipakai untuk satu kolom
    | dan satu aturan tertentu.
    |
    */

    'custom' => [
        'attribute-name' => [
            'rule-name' => 'pesan-khusus',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Nama Atribut Validasi Khusus
    |--------------------------------------------------------------------------
    |
    | Baris berikut dipakai untuk mengganti nama kolom pada pesan galat
    | agar lebih mudah dipahami pengguna, misalnya "Alamat Email"
    | alih-alih "email".
    |
    */

    'attributes' => [
        'name' => 'nama',
        'email' => 'email',
        'password' => 'kata sandi',
        'password_confirmation' => 'konfirmasi kata sandi',
        'current_password' => 'kata sandi saat ini',
        'remember' => 'ingat saya',
    ],

];
