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
            // gaya inline (bukan kelas Tailwind) supaya tidak bergantung pada build CSS
            const wrap = document.createElement('div');
            wrap.style.position = 'relative';
            wrap.style.marginTop = getComputedStyle(el).marginTop;
            el.style.marginTop = '0';
            el.parentNode.insertBefore(wrap, el);
            wrap.appendChild(el);
            const tag = document.createElement('span');
            tag.textContent = 'Rp';
            tag.style.cssText = 'position:absolute;left:12px;top:50%;transform:translateY(-50%);font-size:12px;color:#9ca3af;pointer-events:none;line-height:1';
            wrap.appendChild(tag);
            el.style.paddingLeft = '2.25rem';
        }

        el.addEventListener('input', () => { el.value = fmt(el.value); });
        el.closest('form')?.addEventListener('submit', () => {
            el.closest('form').querySelectorAll('input[data-rupiah]').forEach((i) => { i.value = toRaw(i.value); });
        });
    });
})();
</script>
