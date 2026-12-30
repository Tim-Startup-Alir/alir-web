/* Halaman Donasi (PBI-020): pilih wishlist atau donasi umum, opsi anonim, simpan pending + buka Midtrans Snap Sandbox. */
import { $, $$, esc, icons } from '../landing/util';
import { openModal, closeModal, toast } from '../landing/modal';
import { mountReveal } from '../landing/reveal';
import { rp } from './fx';

const cfg = JSON.parse(document.getElementById('donasi-config')?.textContent || '{}');
const WL = cfg.wishlist || [];
const MIN_NOMINAL = Math.max(1000, Number(cfg.nominalMinimum || 10000));
const st = {
    cat: 'Semua',
    urg: 'all',
    jenis: 'wishlist',
    item: null,
    mode: 'qty',
    qty: 1,
    nom: Math.max(100000, MIN_NOMINAL),
    anon: false,
    name: '',
    loading: false,
};
const URG = { Kritis: 'bg-red', Mendesak: 'bg-amber', Normal: 'bg-teal' };

/* ---------- langkah di header (garis terisi dengan transisi) ---------- */
function flow(n) {
    $$('#flow .fs').forEach((el, i) => {
        el.classList.toggle('on', i + 1 <= n);
        el.style.opacity = i + 1 <= n ? 1 : 0.55;
    });
}
flow(0);
setTimeout(() => flow(1), 350);

/* ---------- filter katalog ---------- */
function drawCat() {
    let n = 0;
    $$('#cat .dc').forEach((c) => {
        const show = (st.cat === 'Semua' || c.dataset.kategori === st.cat) && (st.urg === 'all' || c.dataset.urgensi === st.urg);
        c.classList.toggle('hide', !show);
        if (show) n++;
    });
    const kosong = $('#cat-kosong');
    if (kosong) kosong.classList.toggle('hide', n > 0);
}
$$('#cats .chip').forEach((b) => (b.onclick = () => {
    st.cat = b.dataset.c;
    $$('#cats .chip').forEach((x) => x.classList.toggle('on', x === b));
    drawCat();
}));
$$('#urg button').forEach((b) => (b.onclick = () => {
    st.urg = b.dataset.u;
    $$('#urg button').forEach((x) => x.classList.toggle('on', x === b));
    drawCat();
}));
$$('[data-pick]').forEach((b) => (b.onclick = () => openForm('wishlist', b.dataset.pick)));
$$('[data-pick-umum]').forEach((b) => (b.onclick = () => openForm('umum', null)));

/* ---------- modal Donasi (Wishlist atau Donasi Umum) ---------- */
const sisa = (w) => Math.max(1, w.target - w.terkumpul);
const total = () => (st.jenis === 'wishlist' && st.item && st.mode === 'qty' ? st.qty * st.item.harga : st.nom);
const eqUnits = () => (!st.item ? 0 : (st.mode === 'qty' ? st.qty : Math.max(0, Math.floor(st.nom / st.item.harga))));
const wave = (fill, q) => `<svg viewBox="0 0 2880 100" preserveAspectRatio="none"><path d="M0 50 Q 360 ${q} 720 50 T 1440 50 T 2160 50 T 2880 50 V 100 H 0 Z" fill="${fill}"/></svg>`;

function openForm(jenis, id) {
    const picked = jenis === 'wishlist' ? WL.find((w) => String(w.id) === String(id)) : null;
    if (jenis === 'wishlist' && !picked) return;

    st.jenis = picked ? 'wishlist' : 'umum';
    st.item = picked;
    st.qty = 1;
    st.mode = st.jenis === 'wishlist' ? 'qty' : 'nom';
    st.nom = st.jenis === 'wishlist' ? Math.max(100000, picked.harga, MIN_NOMINAL) : Math.max(50000, MIN_NOMINAL);
    st.anon = false;
    st.name = '';
    st.loading = false;

    flow(2);
    const w = st.item;
    const persen = w && w.target_dana > 0 ? Math.round((w.dana_terkumpul / w.target_dana) * 100) : 0;
    const bannerFoto = w ? w.foto_url : (cfg.fallbackFoto || '');
    const bannerUrg = w ? w.urgensi : 'Donasi Umum';
    const bannerTitle = w ? w.nama : 'Donasi Umum ALIR';
    const bannerSub = w ? `${rp(w.harga)} / ${w.satuan} · ${w.oleh}` : 'Dana darurat fleksibel untuk penanganan banjir Kota Pekalongan';

    const optionsHtml = WL.map((item) => `<option value="${esc(String(item.id))}" ${w && String(w.id) === String(item.id) ? 'selected' : ''}>Wishlist: ${esc(item.nama)} (${esc(item.oleh)})</option>`).join('');

    const b = openModal(`
    <div class="dm-ban">
      <img src="${esc(bannerFoto)}" alt="">
      <div class="dm-shade"></div>
      <button type="button" class="dm-x" data-x aria-label="Tutup"><i data-lucide="x"></i></button>
      <div class="dm-cap">
        <span class="dm-urg ${w ? (URG[w.urgensi] || '') : 'bg-teal'}" id="furg">${esc(bannerUrg)}</span>
        <h2 id="fjudul">${esc(bannerTitle)}</h2>
        <p id="fsub">${esc(bannerSub)}</p>
      </div>
      <div class="dm-waves" aria-hidden="true"><div class="a">${wave('rgba(255,255,255,.35)', 10)}</div><div class="b">${wave('#fff', 0)}</div></div>
    </div>

    <div class="dm-b">
      <div class="dm-who" style="margin-top:0;margin-bottom:14px">
        <label for="ftujuan" style="display:block;font-size:12px;font-weight:700;color:#475569;margin-bottom:6px">Tujuan donasi</label>
        <select id="ftujuan" class="dm-name" style="padding:10px 12px;height:auto">
          <option value="umum" ${st.jenis === 'umum' ? 'selected' : ''}>Donasi Umum (Dana Darurat ALIR)</option>
          ${optionsHtml}
        </select>
      </div>

      <div class="dm-total">
        <small>Total donasi</small>
        <b id="ft">Rp0</b>
        <span id="feq"></span>
        <div class="dm-bar" id="fbar-wrap" style="${w ? '' : 'display:none'}" title="${persen}% kebutuhan terpenuhi"><i id="fbar" style="width:${Math.min(100, persen)}%"></i></div>
        <em id="fbar-txt" style="${w ? '' : 'display:none'}">${persen}% kebutuhan terpenuhi</em>
      </div>

      <div class="dm-tabs" id="fm" style="${st.jenis === 'wishlist' ? '' : 'display:none'}">
        <button type="button" class="${st.mode === 'qty' ? 'on' : ''}" data-m="qty">Per barang</button>
        <button type="button" class="${st.mode === 'nom' ? 'on' : ''}" data-m="nom">Nominal bebas</button>
      </div>

      <div id="fq" class="${st.jenis === 'wishlist' && st.mode === 'qty' ? '' : 'hide'}">
        <div class="dm-qty"><button type="button" data-d="-1" aria-label="Kurangi"><i data-lucide="minus"></i></button><output id="fqn">1</output><button type="button" data-d="1" aria-label="Tambah"><i data-lucide="plus"></i></button></div>
        <div class="dm-unit" id="funit">${esc(w ? w.satuan : '')}</div>
        <div class="dm-quick">${[5, 10, 25].map((q) => `<button type="button" data-q="${q}">+${q}</button>`).join('')}</div>
      </div>
      <div id="fn" class="${st.jenis === 'umum' || st.mode === 'nom' ? '' : 'hide'}">
        <div class="dm-nom"><span>Rp</span><input id="fni" inputmode="numeric" autocomplete="off" aria-label="Nominal donasi" value="${st.nom.toLocaleString('id-ID')}"></div>
        <div class="dm-quick">${[50000, 100000, 250000, 500000, 1000000].map((n) => `<button type="button" data-n="${n}">${n >= 1e6 ? '1 jt' : n / 1000 + ' rb'}</button>`).join('')}</div>
      </div>

      <div class="dm-who">
        <div class="dm-fl"><input class="dm-name" id="fnm" placeholder=" " autocomplete="name"><label for="fnm">Nama Anda</label></div>
        <div class="dm-err hide" id="fer">Isi nama Anda atau pilih anonim.</div>
        <label class="dm-anon"><input type="checkbox" id="fan"><span class="dm-sw"></span>Tampilkan sebagai Anonim</label>
      </div>
      <div class="dm-err hide" id="fserv" style="margin-top:8px"></div>
    </div>

    <div class="dm-f">
      <button type="button" class="dm-go" id="fgo">Lanjut bayar<i data-lucide="arrow-right"></i></button>
      <p><i data-lucide="shield-check"></i>Pembayaran Midtrans Snap (Sandbox) · minimal ${rp(MIN_NOMINAL)}</p>
    </div>`,
    { cls: 'dm', label: 'Form donasi', onClose: () => flow(1) });

    let shown = 0, raf = 0;
    const setTotal = (to) => {
        cancelAnimationFrame(raf);
        const from = shown, t0 = performance.now(), el = $('#ft', b);
        if (!el) return;
        const f = (t) => {
            const k = Math.min(1, (t - t0) / 280), e = 1 - Math.pow(1 - k, 3);
            shown = from + (to - from) * e;
            el.textContent = rp(shown);
            if (k < 1) raf = requestAnimationFrame(f);
        };
        raf = requestAnimationFrame(f);
    };

    const syncTargetUI = () => {
        const cur = st.item;
        const p = cur && cur.target_dana > 0 ? Math.round((cur.dana_terkumpul / cur.target_dana) * 100) : 0;
        $('#fjudul', b).textContent = cur ? cur.nama : 'Donasi Umum ALIR';
        $('#fsub', b).textContent = cur ? `${rp(cur.harga)} / ${cur.satuan} · ${cur.oleh}` : 'Dana darurat fleksibel untuk penanganan banjir Kota Pekalongan';
        $('#furg', b).textContent = cur ? cur.urgensi : 'Donasi Umum';
        $('#furg', b).className = `dm-urg ${cur ? (URG[cur.urgensi] || '') : 'bg-teal'}`;
        $('#fbar-wrap', b).style.display = cur ? '' : 'none';
        $('#fbar-txt', b).style.display = cur ? '' : 'none';
        if (cur) {
            $('#fbar', b).style.width = `${Math.min(100, p)}%`;
            $('#fbar-txt', b).textContent = `${p}% kebutuhan terpenuhi`;
            $('#funit', b).textContent = cur.satuan;
        }
        $('#fm', b).style.display = cur ? '' : 'none';
        if (!cur) st.mode = 'nom';
        $$('#fm button', b).forEach((y) => y.classList.toggle('on', y.dataset.m === st.mode));
        $('#fq', b).classList.toggle('hide', !(cur && st.mode === 'qty'));
        $('#fn', b).classList.toggle('hide', Boolean(cur && st.mode === 'qty'));
    };

    const sync = () => {
        const t = total();
        setTotal(t);
        $('#fqn', b).textContent = st.qty;
        if (st.jenis === 'wishlist' && st.item) {
            $('#feq', b).textContent = st.mode === 'qty'
                ? `${st.qty} ${st.item.satuan} × ${rp(st.item.harga)}`
                : `Setara ± ${eqUnits()} ${st.item.satuan} ${st.item.nama}`;
        } else {
            $('#feq', b).textContent = 'Dialokasikan untuk kebutuhan darurat banjir Kota Pekalongan';
        }
        $('#fgo', b).disabled = st.loading || t < MIN_NOMINAL;
        $$('#fn [data-n]', b).forEach((c) => c.classList.toggle('on', +c.dataset.n === st.nom));
    };

    $('#ftujuan', b).onchange = (e) => {
        const val = e.target.value;
        if (val === 'umum') {
            st.jenis = 'umum';
            st.item = null;
            st.mode = 'nom';
        } else {
            st.jenis = 'wishlist';
            st.item = WL.find((item) => String(item.id) === String(val)) || null;
            st.qty = 1;
            st.mode = 'qty';
        }
        syncTargetUI();
        sync();
    };

    $('[data-x]', b).onclick = () => closeModal(b);
    $$('#fm button', b).forEach((x) => (x.onclick = () => {
        st.mode = x.dataset.m;
        $$('#fm button', b).forEach((y) => y.classList.toggle('on', y === x));
        $('#fq', b).classList.toggle('hide', st.mode !== 'qty');
        $('#fn', b).classList.toggle('hide', st.mode !== 'nom');
        sync();
    }));
    $$('.dm-qty button', b).forEach((x) => (x.onclick = () => {
        if (!st.item) return;
        st.qty = Math.max(1, Math.min(sisa(st.item) * 10, st.qty + +x.dataset.d));
        sync();
    }));
    $$('#fq [data-q]', b).forEach((x) => (x.onclick = () => {
        if (!st.item) return;
        st.qty = Math.max(1, st.qty + +x.dataset.q);
        sync();
    }));
    $('#fni', b).oninput = (e) => {
        st.nom = +e.target.value.replace(/\D/g, '') || 0;
        e.target.value = st.nom ? st.nom.toLocaleString('id-ID') : '';
        sync();
    };
    $$('#fn [data-n]', b).forEach((x) => (x.onclick = () => {
        st.nom = +x.dataset.n;
        $('#fni', b).value = st.nom.toLocaleString('id-ID');
        sync();
    }));
    $('#fan', b).onchange = (e) => {
        st.anon = e.target.checked;
        $('#fnm', b).disabled = st.anon;
        $('#fnm', b).classList.remove('err');
        $('#fer', b).classList.add('hide');
    };
    $('#fnm', b).oninput = (e) => {
        st.name = e.target.value;
        e.target.classList.remove('err');
        $('#fer', b).classList.add('hide');
    };

    $('#fgo', b).onclick = async () => {
        const servErr = $('#fserv', b);
        servErr.classList.add('hide');

        if (!st.anon && !st.name.trim()) {
            const n = $('#fnm', b);
            n.classList.remove('err');
            void n.offsetWidth;
            n.classList.add('err');
            n.focus();
            $('#fer', b).classList.remove('hide');
            return;
        }

        const nominal = total();
        if (nominal < MIN_NOMINAL) {
            servErr.textContent = `Nominal donasi minimal ${rp(MIN_NOMINAL)}.`;
            servErr.classList.remove('hide');
            return;
        }

        const btn = $('#fgo', b);
        st.loading = true;
        btn.disabled = true;
        btn.textContent = 'Memproses...';

        try {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
            const res = await fetch(cfg.postUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({
                    jenis_donasi: st.jenis,
                    wishlist_donasi_id: st.jenis === 'wishlist' && st.item ? st.item.id : null,
                    nominal,
                    anonim: st.anon,
                    nama: st.anon ? null : st.name.trim(),
                }),
            });

            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.snap_token) {
                const firstErr = data.errors ? Object.values(data.errors).flat()[0] : null;
                servErr.textContent = firstErr || data.message || 'Gagal memulai pembayaran donasi.';
                servErr.classList.remove('hide');
                return;
            }

            closeModal(b);
            flow(3);

            if (window.snap && typeof window.snap.pay === 'function') {
                window.snap.pay(data.snap_token, {
                    onSuccess: () => {
                        toast(`Pembayaran donasi ${data.order_id} berhasil diterima!`, 'ok');
                        setTimeout(() => window.location.reload(), 1200);
                    },
                    onPending: () => {
                        toast(`Donasi ${data.order_id} berstatus Menunggu Pembayaran.`, 'warn');
                    },
                    onError: () => {
                        toast(`Pembayaran donasi ${data.order_id} gagal diproses.`, 'warn');
                    },
                    onClose: () => {
                        toast(`Donasi ${data.order_id} tersimpan (Menunggu Pembayaran).`, 'warn');
                        flow(1);
                    },
                });
            } else {
                toast(`Donasi ${data.order_id} tersimpan (Menunggu Pembayaran), namun jendela Midtrans Snap gagal dimuat.`, 'warn');
            }
        } catch {
            servErr.textContent = 'Terjadi gangguan jaringan saat menghubungi server.';
            servErr.classList.remove('hide');
        } finally {
            st.loading = false;
            if (document.body.contains(btn)) {
                btn.disabled = total() < MIN_NOMINAL;
                btn.innerHTML = 'Lanjut bayar<i data-lucide="arrow-right"></i>';
                icons();
            }
        }
    };

    sync();
    icons();
}

const pre = new URLSearchParams(location.search).get('item');
if (pre === 'umum') {
    setTimeout(() => openForm('umum', null), 500);
} else if (pre && WL.some((w) => String(w.id) === String(pre))) {
    setTimeout(() => openForm('wishlist', pre), 500);
}

icons();
mountReveal();
