/**
 * File: script.js
 * Deskripsi: Logika interaksi untuk frontend KanvasSuara
 */

document.addEventListener('DOMContentLoaded', function() {
    
    // ==========================================
    // 1. Logika Filter Kategori Event
    // ==========================================
    const filterBtns = document.querySelectorAll('.filter-btn');
    const eventCards = document.querySelectorAll('.event-card');

    filterBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            // Hapus kelas warna aktif dari semua tombol filter
            filterBtns.forEach(b => {
                b.classList.remove('text-brand-primary');
            });
            
            // Tambahkan kelas warna aktif ke tombol yang baru saja diklik
            btn.classList.add('text-brand-primary');

            // Ambil nilai kategori dari tombol yang diklik
            const filterValue = btn.getAttribute('data-filter');

            // Tampilkan atau sembunyikan kartu event
            eventCards.forEach(card => {
                const category = card.getAttribute('data-category');
                
                // Jika pilih "Semua" atau kategorinya cocok, tampilkan
                if (filterValue === 'all' || filterValue === category) {
                    card.classList.remove('hidden-event');
                } else {
                    card.classList.add('hidden-event');
                }
            });
        });
    });

    // ==========================================
    // 2. Interaksi Tombol Alert (Bonus)
    // ==========================================
    // Opsional: Anda bisa memindahkan fungsi onClick dari HTML ke sini agar HTML lebih bersih.
    
    const notifButtons = document.querySelectorAll('.btn-notif');
    notifButtons.forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault(); // Mencegah reload halaman
            const message = this.getAttribute('data-message');
            if(message) {
                alert(message);
            }
        });
    });
});