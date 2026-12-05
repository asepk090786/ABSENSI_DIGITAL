# Integrasi SSO SIMADIS–e-Rapor

SIMADIS menerbitkan token SSO bertanda tangan HMAC yang berlaku 60 detik.
e-Rapor memvalidasi token dan menandainya sudah dipakai setelah berhasil
memilih akun lokal. Tidak ada password yang dikirim.

Konfigurasikan URL penerima pada SIMADIS dan gunakan nilai rahasia yang sama
pada kedua aplikasi:

```dotenv
# SIMADIS
ERAPOR_SSO_URL=https://<host-erapor>/sso/simadis
SIMADIS_SSO_SECRET=<rahasia-bersama>

# e-Rapor
SIMADIS_SSO_SECRET=<rahasia-bersama>
```

Guru BK masuk ke akun guru e-Rapor berdasarkan NIP dan pemetaan guru yang sudah
tersinkron. Saat Admin SIMADIS pertama kali login, e-Rapor membuat akun admin,
profil admin, dan pemetaan berdasarkan ID pengguna SIMADIS. Login berikutnya
memperbarui username, email, nama, NIP, serta jenis kelamin pada pemetaan yang
sama. Password tidak disinkronkan; akun baru mendapat password acak yang tidak
dikirim ke SIMADIS.

Jika username atau email yang sama sudah dipakai akun e-Rapor non-admin,
sinkronisasi ditolak dan role akun itu tidak dinaikkan. Akun admin e-Rapor yang
sudah dinonaktifkan juga tidak diaktifkan kembali oleh SSO.

Pastikan migrasi e-Rapor untuk pemetaan SIMADIS dan token SSO sudah dijalankan,
kemudian uji login Guru BK serta Admin. Gunakan HTTPS untuk alamat publik kedua
aplikasi dan jangan menaruh nilai rahasia di repository.
