{{-- Format rupiah otomatis untuk input [data-rupiah]: 1.500.000 (desimal pakai koma), dikirim sebagai angka biasa --}}
<script>
(function () {
    const fmt = (raw) => {
        let s = String(raw).replace(/[^\d,]/g, '');
        const i = s.indexOf(',');
        let int = i === -1 ? s : s.slice(0, i);
        let dec = i === -1 ? null : s.slice(i + 1).replace(/,/g, '').slice(0, 2);
        int = int.replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        return dec === null ? int : (int || '0') + ',' + dec;
    };
    const toRaw = (v) => v.replace(/\./g, '').replace(',', '.');

    document.querySelectorAll('input[data-rupiah]').forEach((el) => {
        // nilai awal dari server memakai titik desimal (mis. 29166.67)
        if (el.value) el.value = fmt(el.value.replace('.', ','));

        if (!el.dataset.compact) {
            const wrap = document.createElement('div');
            wrap.className = 'relative';
            el.parentNode.insertBefore(wrap, el);
            wrap.appendChild(el);
            const tag = document.createElement('span');
            tag.textContent = 'Rp';
            tag.className = 'pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs text-gray-400';
            wrap.appendChild(tag);
            el.classList.add('pl-9');
        }

        el.addEventListener('input', () => { el.value = fmt(el.value); });
        el.closest('form')?.addEventListener('submit', () => {
            el.closest('form').querySelectorAll('input[data-rupiah]').forEach((i) => { i.value = toRaw(i.value); });
        });
    });
})();
</script>
