let cart = [];
let wishlist = [];
let currentOrderId = null;
let currentOrderDate = null;
let lastOrderTotals = {
    subtotal: 0,
    discountAmount: 0,
    ongkirAmount: 0,
    shippingMethod: 'Ambil Sendiri (Pickup)',
    finalTotal: 0
};
let lastSearchedOrders = [];

const STORAGE_KEYS = {
    cart: 'mamah_catering_cart_v1',
    wishlist: 'mamah_catering_wishlist_v1'
};

function escapeHtml(text) {
    return String(text ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function formatRupiah(num) {
    const n = Number(num) || 0;
    return 'Rp ' + n.toLocaleString('id-ID');
}

function loadStateFromStorage() {
    try {
        const savedCart = localStorage.getItem(STORAGE_KEYS.cart);
        const savedWishlist = localStorage.getItem(STORAGE_KEYS.wishlist);
        cart = savedCart ? JSON.parse(savedCart) : [];
        wishlist = savedWishlist ? JSON.parse(savedWishlist) : [];
        if (!Array.isArray(cart)) cart = [];
        if (!Array.isArray(wishlist)) wishlist = [];
    } catch (err) {
        cart = [];
        wishlist = [];
    }
}

function saveStateToStorage() {
    try {
        localStorage.setItem(STORAGE_KEYS.cart, JSON.stringify(cart));
        localStorage.setItem(STORAGE_KEYS.wishlist, JSON.stringify(wishlist));
    } catch (err) {
        // Abaikan jika storage penuh atau diblokir
    }
}

function extractProductFromCard(card) {
    if (!card) {
        return { id: 'menu-catering', name: 'Menu Catering', price: 0, img: 'logo.jpeg' };
    }
    const name = card.querySelector('.product-info h3')?.innerText.trim() || 'Menu Catering';
    const priceText = card.querySelector('.product-bottom strong')?.innerText || '0';
    const price = parseInt(priceText.replace(/[^0-9]/g, ''), 10) || 0;
    const img = card.querySelector('.product-img img')?.getAttribute('src') || 'logo.jpeg';
    return {
        id: name.toLowerCase().replace(/\s+/g, '-'),
        name,
        price,
        img
    };
}

function initProductActions() {
    const cards = document.querySelectorAll('.menu-section .product');
    cards.forEach((card) => {
        const productData = extractProductFromCard(card);

        const addBtn = card.querySelector('.product-bottom a[href="#cart"]');
        if (addBtn) {
            addBtn.onclick = function (event) {
                if (typeof isUserLoggedIn !== 'undefined' && !isUserLoggedIn) {
                    event.preventDefault();
                    alert('Silakan login atau daftar akun terlebih dahulu untuk melakukan pemesanan!');
                    window.location.href = 'login.php?redirect=index.php#cart';
                    return;
                }
                event.preventDefault();
                addToCart(productData);
                openCart();
            };
        }

        const wishBtn = card.querySelector('button[onclick*="toggleWishlistFromCard"]');
        if (wishBtn) {
            wishBtn.onclick = function (event) {
                if (event) event.preventDefault();
                toggleWishlist(productData, wishBtn);
            };
        }
    });

    syncWishlistIcons();
}

function toggleWishlistFromCard(btnEl) {
    const card = btnEl ? btnEl.closest('.product') : null;
    if (!card) return;
    const productData = extractProductFromCard(card);
    toggleWishlist(productData, btnEl);
}

function addToCart(item) {
    const existing = cart.find((c) => c.name === item.name);
    if (existing) {
        existing.qty += 1;
    } else {
        cart.push({
            id: item.id || item.name,
            name: item.name,
            price: Number(item.price) || 0,
            qty: 1,
            img: item.img || 'logo.jpeg'
        });
    }
    saveStateToStorage();
    renderCart();
}

function updateCartQty(index, delta) {
    if (!cart[index]) return;
    cart[index].qty += delta;
    if (cart[index].qty <= 0) {
        cart.splice(index, 1);
    }
    saveStateToStorage();
    renderCart();
}

function setCartQty(index, value) {
    if (!cart[index]) return;
    const parsed = parseInt(String(value).replace(/[^0-9]/g, ''), 10);
    if (isNaN(parsed) || parsed <= 0) {
        cart.splice(index, 1);
    } else {
        cart[index].qty = parsed;
    }
    saveStateToStorage();
    renderCart();
}

function removeCartItem(index) {
    if (!cart[index]) return;
    cart.splice(index, 1);
    saveStateToStorage();
    renderCart();
}

function getSelectedShipping() {
    const selectEl = document.getElementById('metodePengiriman');
    if (!selectEl) {
        return { method: 'Ambil Sendiri (Pickup)', ongkir: 0 };
    }
    const selectedOpt = selectEl.options[selectEl.selectedIndex];
    const ongkir = parseInt(selectedOpt?.getAttribute('data-ongkir') || '0', 10) || 0;
    return {
        method: selectedOpt ? selectedOpt.value : 'Ambil Sendiri (Pickup)',
        ongkir
    };
}

function validatePoLeadTime(totalQty, dateStr) {
    const notifBox = document.getElementById('poWarningNotif');
    if (notifBox) {
        notifBox.style.display = 'none';
        notifBox.innerText = '';
    }

    let minDays = 0;
    if (totalQty >= 500) minDays = 7;
    else if (totalQty >= 200) minDays = 3;

    if (minDays === 0 || !dateStr) {
        return true;
    }

    const today = new Date();
    today.setHours(0, 0, 0, 0);

    const parts = dateStr.split('-');
    if (parts.length !== 3) return false;
    const chosenDate = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
    chosenDate.setHours(0, 0, 0, 0);

    const diffDays = Math.round((chosenDate.getTime() - today.getTime()) / (1000 * 60 * 60 * 24));
    if (diffDays < minDays) {
        if (notifBox) {
            notifBox.style.display = 'block';
            notifBox.innerText = `Pesanan ${totalQty} porsi membutuhkan minimal PO ${minDays} hari sebelum tanggal acara.`;
        }
        return false;
    }
    return true;
}

function calculateCartTotal() {
    const subtotal = cart.reduce((total, item) => total + (item.price * item.qty), 0);
    const totalQty = cart.reduce((total, item) => total + item.qty, 0);
    const shipping = getSelectedShipping();

    const countBadge = document.getElementById('cartCount');
    if (countBadge) {
        countBadge.innerText = totalQty;
    }

    const topQtyEl = document.getElementById('cartTotalQtyTop');
    if (topQtyEl) {
        topQtyEl.innerText = `${totalQty} porsi`;
    }

    let discountPercent = 0;
    if (totalQty >= 200) discountPercent = 20;
    else if (totalQty >= 150) discountPercent = 15;
    else if (totalQty >= 100) discountPercent = 10;

    const discountAmount = Math.round(subtotal * discountPercent / 100);
    const ongkirAmount = subtotal > 0 ? shipping.ongkir : 0;
    const finalTotal = Math.max(0, subtotal - discountAmount + ongkirAmount);

    lastOrderTotals = {
        subtotal,
        discountAmount,
        ongkirAmount,
        shippingMethod: shipping.method,
        finalTotal
    };

    if (document.getElementById('subtotalDisplay')) {
        document.getElementById('subtotalDisplay').innerText = formatRupiah(subtotal);
    }
    if (document.getElementById('ongkirDisplay')) {
        document.getElementById('ongkirDisplay').innerText = formatRupiah(ongkirAmount);
    }
    if (document.getElementById('step1TotalDisplay')) {
        document.getElementById('step1TotalDisplay').innerText = formatRupiah(finalTotal);
    }
    if (document.getElementById('finalPriceDisplay')) {
        document.getElementById('finalPriceDisplay').innerText = formatRupiah(finalTotal);
    }

    const discountContainer = document.getElementById('discountContainer');
    if (discountContainer) {
        if (discountPercent > 0) {
            discountContainer.style.display = 'flex';
            document.getElementById('discountLabel').innerText = `Diskon ${discountPercent}%:`;
            document.getElementById('discountDisplay').innerText = `- ${formatRupiah(discountAmount)}`;
        } else {
            discountContainer.style.display = 'none';
        }
    }

    const tglInput = document.getElementById('tanggalPesanan');
    validatePoLeadTime(totalQty, tglInput ? tglInput.value : '');

    return lastOrderTotals;
}

function renderCart() {
    const itemsEl = document.getElementById('cartItems');
    const emptyEl = document.getElementById('cartEmpty');
    const checkoutArea = document.getElementById('cartCheckoutArea');

    if (!itemsEl || !emptyEl || !checkoutArea) {
        calculateCartTotal();
        return;
    }

    if (cart.length === 0) {
        itemsEl.innerHTML = '';
        emptyEl.style.display = 'block';
        checkoutArea.style.display = 'none';
        calculateCartTotal();
        return;
    }

    emptyEl.style.display = 'none';
    checkoutArea.style.display = 'block';

    itemsEl.innerHTML = cart.map((item, idx) => `
        <div class="cart-item-row" style="display:flex; align-items:center; justify-content:space-between; gap:10px; padding:10px 0; border-bottom:1px solid #e5e7eb;">
            <div style="display:flex; align-items:center; gap:10px; min-width:0;">
                <img src="${escapeHtml(item.img)}" alt="${escapeHtml(item.name)}" style="width:48px; height:48px; object-fit:cover; border-radius:8px; flex-shrink:0;" onerror="this.src='logo.jpeg'">
                <div style="min-width:0;">
                    <div style="font-weight:700; font-size:13px; color:#111827;">${escapeHtml(item.name)}</div>
                    <div style="font-size:12px; color:#059669; font-weight:600;">${formatRupiah(item.price)} / porsi</div>
                </div>
            </div>
            <div style="display:flex; align-items:center; gap:6px; flex-shrink:0;">
                <button type="button" onclick="updateCartQty(${idx}, -1)" style="width:26px; height:26px; border:1px solid #d1d5db; border-radius:6px; background:#fff; cursor:pointer; font-weight:700;">-</button>
                <input type="number" min="1" value="${item.qty}" onchange="setCartQty(${idx}, this.value)" style="width:58px; height:26px; padding:0 4px; text-align:center; border:1px solid #d1d5db; border-radius:6px; font-size:13px; font-weight:700; background:#fff;">
                <button type="button" onclick="updateCartQty(${idx}, 1)" style="width:26px; height:26px; border:1px solid #d1d5db; border-radius:6px; background:#fff; cursor:pointer; font-weight:700;">+</button>
                <button type="button" onclick="removeCartItem(${idx})" title="Hapus" style="margin-left:4px; border:none; background:transparent; color:#ef4444; cursor:pointer; font-size:14px;">
                    <i class="fa-solid fa-trash"></i>
                </button>
            </div>
        </div>
    `).join('');

    calculateCartTotal();
}

function openCart() {
    const popup = document.getElementById('cart');
    if (!popup) return;
    popup.classList.add('active');
    popup.style.display = 'flex';
    goToStep1();
    renderCart();
}

function closeCart() {
    const popup = document.getElementById('cart');
    if (!popup) return;
    popup.classList.remove('active');
    popup.style.display = 'none';
}

function goToStep1() {
    document.getElementById('step-1').style.display = 'block';
    document.getElementById('step-2').style.display = 'none';
    document.getElementById('step-3').style.display = 'none';
}

function goToStep2(event) {
    if (event) event.preventDefault();
    if (cart.length === 0) {
        alert('Keranjang masih kosong.');
        return;
    }

    const totalQty = cart.reduce((sum, item) => sum + item.qty, 0);
    const tglInput = document.getElementById('tanggalPesanan');
    const tglVal = tglInput ? tglInput.value : '';
    if (!tglVal) {
        alert('Silakan pilih Tanggal Pesanan terlebih dahulu.');
        if (tglInput) tglInput.focus();
        return;
    }

    if (!validatePoLeadTime(totalQty, tglVal)) {
        alert('Tanggal pesanan belum memenuhi ketentuan minimal hari Pre-Order (PO).');
        return;
    }

    const totals = calculateCartTotal();
    if (document.getElementById('finalPriceDisplay')) {
        document.getElementById('finalPriceDisplay').innerText = formatRupiah(totals.finalTotal);
    }

    document.getElementById('step-1').style.display = 'none';
    document.getElementById('step-2').style.display = 'block';
    document.getElementById('step-3').style.display = 'none';
}

function toggleQrisView(radioEl) {
    const qrisBox = document.getElementById('qrisContainer');
    if (!qrisBox) return;
    qrisBox.style.display = radioEl && radioEl.value === 'QRIS' ? 'block' : 'none';
}

async function goToStep3(event) {
    if (event) event.preventDefault();

    const selectedPayment = document.querySelector('input[name="paymentMethod"]:checked');
    if (!selectedPayment) {
        alert('Silakan pilih metode pembayaran terlebih dahulu.');
        return;
    }

    const totals = calculateCartTotal();
    const nama = document.getElementById('nama')?.value.trim() || '';
    const telepon = document.getElementById('telepon')?.value.trim() || '';
    const alamat = document.getElementById('alamat')?.value.trim() || '';
    const kecamatan = document.getElementById('kecamatan')?.value.trim() || '';
    const kelurahan = document.getElementById('kelurahan')?.value.trim() || '';
    const kodePos = document.getElementById('kodePos')?.value.trim() || '';
    const tanggalPesan = document.getElementById('tanggalPesanan')?.value.trim() || '';
    const catatan = document.getElementById('catatan')?.value.trim() || '';
    const metodePembayaran = selectedPayment.value;

    const detailItems = cart
        .map((item) => `${item.name} (${item.qty}x)`)
        .join(', ') + ` | Pengiriman: ${totals.shippingMethod} (${formatRupiah(totals.ongkirAmount)})`;

    const formData = new FormData();
    formData.append('nama', nama);
    formData.append('telepon', telepon);
    formData.append('alamat', alamat);
    formData.append('kecamatan', kecamatan);
    formData.append('kelurahan', kelurahan);
    formData.append('kode_pos', kodePos);
    formData.append('tanggal_pesan', tanggalPesan);
    formData.append('catatan', catatan);
    formData.append('detail_pesanan', detailItems);
    formData.append('total_harga', String(totals.finalTotal));
    formData.append('metode_pembayaran', metodePembayaran);

    const submitBtn = event.target.querySelector('button[type="submit"]');
    const origText = submitBtn ? submitBtn.innerHTML : '';
    if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.innerHTML = 'Memproses...';
    }

    try {
        const response = await fetch('proses_pesanan.php', {
            method: 'POST',
            body: formData
        });
        const result = await response.json();

        if (!response.ok || result.status !== 'success') {
            alert(result.message || 'Gagal menyimpan pesanan.');
            return;
        }

        currentOrderId = result.order_id;
        currentOrderDate = tanggalPesan;
        populateStep3Summary(result.order_id, tanggalPesan, metodePembayaran, totals);

        document.getElementById('step-1').style.display = 'none';
        document.getElementById('step-2').style.display = 'none';
        document.getElementById('step-3').style.display = 'block';
    } catch (err) {
        alert('Terjadi kesalahan koneksi ke server.');
    } finally {
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = origText;
        }
    }
}

function populateStep3Summary(orderId, tanggalPesan, metodePembayaran, totals) {
    if (document.getElementById('confirmOrderId')) {
        document.getElementById('confirmOrderId').innerText = orderId;
    }
    if (document.getElementById('confirmTanggalPesan')) {
        document.getElementById('confirmTanggalPesan').innerText = tanggalPesan || '-';
    }

    const tbody = document.getElementById('confirmOrderItems');
    if (tbody) {
        tbody.innerHTML = cart.map((item) => {
            const lineTotal = item.price * item.qty;
            return `
                <tr>
                    <td>${escapeHtml(item.name)}</td>
                    <td style="text-align:center;">${item.qty}</td>
                    <td style="text-align:right;">${formatRupiah(item.price)}</td>
                    <td style="text-align:right;">${formatRupiah(lineTotal)}</td>
                </tr>
            `;
        }).join('');
    }

    const totalMenu = cart.reduce((sum, item) => sum + item.qty, 0);
    if (document.getElementById('confirmTotalItemsCount')) {
        document.getElementById('confirmTotalItemsCount').innerText = `${totalMenu} porsi`;
    }
    if (document.getElementById('confirmLeftTotal')) {
        document.getElementById('confirmLeftTotal').innerText = formatRupiah(totals.finalTotal);
    }
    if (document.getElementById('confirmPaymentCard')) {
        document.getElementById('confirmPaymentCard').innerHTML = `
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
                <div>
                    <strong>${escapeHtml(metodePembayaran)}</strong>
                    <div style="font-size:12px; color:#6b7280;">Pengiriman: ${escapeHtml(totals.shippingMethod)}</div>
                </div>
                <span style="font-size:12px; font-weight:700; color:#059669;">Menunggu Bukti</span>
            </div>
        `;
    }

    if (document.getElementById('confirmSubtotal')) {
        document.getElementById('confirmSubtotal').innerText = formatRupiah(totals.subtotal);
    }

    const discRow = document.getElementById('confirmDiscountRow');
    if (discRow) {
        if (totals.discountAmount > 0) {
            discRow.style.display = 'flex';
            if (document.getElementById('confirmDiscount')) {
                document.getElementById('confirmDiscount').innerText = `- ${formatRupiah(totals.discountAmount)}`;
            }
        } else {
            discRow.style.display = 'none';
        }
    }

    if (document.getElementById('confirmOngkir')) {
        document.getElementById('confirmOngkir').innerText = formatRupiah(totals.ongkirAmount);
    }
    if (document.getElementById('confirmFinalTotal')) {
        document.getElementById('confirmFinalTotal').innerText = formatRupiah(totals.finalTotal);
    }
}

async function finishOrder() {
    const fileInput = document.getElementById('buktiBayar');
    const file = fileInput && fileInput.files ? fileInput.files[0] : null;

    const confirmEl = document.getElementById('confirmOrderId');
    const domText = confirmEl ? confirmEl.innerText.trim() : '';
    const matchMc = domText.match(/MC-\d+/i);
    const orderIdToSend = (currentOrderId || (matchMc ? matchMc[0] : domText) || '').trim();

    if (!orderIdToSend || orderIdToSend === 'MC-2026-0000') {
        alert('Nomor pesanan belum tersedia.');
        return;
    }

    if (!file) {
        alert('Silakan pilih file gambar bukti transfer/pembayaran terlebih dahulu.');
        return;
    }

    const formData = new FormData();
    formData.append('order_id', orderIdToSend);
    formData.append('buktiBayar', file);

    try {
        const response = await fetch('upload_bukti.php', {
            method: 'POST',
            body: formData,
            credentials: 'same-origin'
        });

        const rawText = await response.text();
        let result = null;
        try {
            result = JSON.parse(rawText);
        } catch (parseErr) {
            alert(`Respons upload bukan JSON (HTTP ${response.status}):\n` + rawText.slice(0, 200));
            return;
        }

        if (!response.ok || result.status !== 'success') {
            alert(result.message || 'Gagal mengunggah bukti pembayaran.');
            return;
        }

        alert(`Bukti pembayaran berhasil diunggah untuk pesanan ${orderIdToSend}!`);
        cart = [];
        currentOrderId = null;
        saveStateToStorage();
        renderCart();
        if (fileInput) fileInput.value = '';
        if (document.getElementById('namaFileBukti')) {
            document.getElementById('namaFileBukti').innerText = 'Belum ada file dipilih';
        }
        closeCart();
    } catch (err) {
        alert('Gagal menghubungi upload_bukti.php: ' + (err && err.message ? err.message : 'Network error'));
    }
}

function openStatusModal() {
    const modal = document.getElementById('status-modal');
    if (!modal) return;
    modal.classList.add('active');
    modal.style.display = 'flex';
}

function closeStatusModal() {
    const modal = document.getElementById('status-modal');
    if (!modal) return;
    modal.classList.remove('active');
    modal.style.display = 'none';
}

function ensureInvoiceDetailBox() {
    let invoiceBox = document.getElementById('invoiceDetailArea');
    if (invoiceBox) return invoiceBox;

    const statusResult = document.getElementById('statusResultArea') || document.getElementById('orderStatusResult');
    if (!statusResult) return null;

    invoiceBox = document.createElement('div');
    invoiceBox.id = 'invoiceDetailArea';
    invoiceBox.style.display = 'none';
    invoiceBox.style.marginTop = '12px';
    invoiceBox.style.padding = '12px';
    invoiceBox.style.border = '1px solid #e5e7eb';
    invoiceBox.style.borderRadius = '8px';
    invoiceBox.style.background = '#f9fafb';
    statusResult.appendChild(invoiceBox);
    return invoiceBox;
}

function renderReturnStatusBadge(order) {
    const ret = order && order.pengembalian ? order.pengembalian : null;
    if (!ret) return '';

    const statusText = String(ret.status || 'Menunggu Review');
    const lower = statusText.toLowerCase();

    let bg = '#fef3c7';
    let color = '#92400e';
    if (lower.includes('setuju') || lower.includes('selesai')) {
        bg = '#dcfce7';
        color = '#166534';
    } else if (lower.includes('tolak')) {
        bg = '#fee2e2';
        color = '#991b1b';
    }

    const catatanHtml = ret.catatan_admin
        ? `<div style="margin-top:3px; color:#374151;">Catatan Admin: <strong>${escapeHtml(ret.catatan_admin)}</strong></div>`
        : '';

    return `
        <div style="margin-top:6px; padding:7px 9px; border-radius:7px; background:${bg}; color:${color}; font-size:11px;">
            <div><strong>Status Retur/Tukar (${escapeHtml(ret.jenis || 'Pengajuan')}): ${escapeHtml(statusText)}</strong></div>
            ${catatanHtml}
        </div>
    `;
}

function renderOrderActionButtons(index) {
    return `
        <div style="margin-top:8px; display:flex; gap:6px; flex-wrap:wrap;">
            <button type="button" onclick="showOrderInvoice(${index})" style="padding:5px 10px; border:1px solid #d1d5db; border-radius:6px; background:#fff; color:#111827; font-size:11px; font-weight:600; cursor:pointer;">
                <i class="fa-solid fa-file-invoice"></i> Lihat Invoice
            </button>
            <button type="button" onclick="openReturnForm(${index})" style="padding:5px 10px; border:0; border-radius:6px; background:#e11d48; color:#fff; font-size:11px; font-weight:600; cursor:pointer;">
                <i class="fa-solid fa-rotate-left"></i> Ajukan Retur/Tukar
            </button>
        </div>
    `;
}

function openReturnForm(index) {
    const order = lastSearchedOrders[index];
    const invoiceBox = ensureInvoiceDetailBox();
    if (!order || !invoiceBox) return;

    const safeOrderId = escapeHtml(order.id);
    const safeNama = escapeHtml(order.nama);

    invoiceBox.style.display = 'block';
    invoiceBox.innerHTML = `
        <div style="border-bottom:1px solid #e5e7eb; padding-bottom:8px; margin-bottom:10px; display:flex; justify-content:space-between; align-items:center; gap:8px;">
            <div>
                <strong style="font-size:14px; color:#111827;">AJUKAN PENGEMBALIAN / PENUKARAN</strong>
                <div style="font-size:11px; color:#6b7280;">Pesanan ${safeOrderId} • ${safeNama}</div>
            </div>
            <button type="button" onclick="showOrderInvoice(${index})" style="padding:4px 8px; border:1px solid #d1d5db; border-radius:6px; background:#fff; font-size:11px; cursor:pointer;">Kembali ke Invoice</button>
        </div>
        <form onsubmit="submitReturnRequest(event, '${safeOrderId}')" style="display:flex; flex-direction:column; gap:8px; font-size:12px;">
            <div>
                <label style="display:block; font-weight:700; margin-bottom:4px;">Jenis Pengajuan</label>
                <select id="returnJenisInput" style="width:100%; padding:7px 10px; border:1px solid #d1d5db; border-radius:6px; background:#fff;">
                    <option value="Penukaran Menu">Penukaran Menu</option>
                    <option value="Pengembalian Dana">Pengembalian Dana</option>
                    <option value="Penyesuaian Porsi">Penyesuaian Porsi</option>
                </select>
            </div>
            <div>
                <label style="display:block; font-weight:700; margin-bottom:4px;">Nominal Penyesuaian (Opsional, Rp)</label>
                <input type="number" id="returnNominalInput" min="0" value="0" style="width:100%; padding:7px 10px; border:1px solid #d1d5db; border-radius:6px;">
            </div>
            <div>
                <label style="display:block; font-weight:700; margin-bottom:4px;">Alasan / Kendala Pesanan *</label>
                <textarea id="returnAlasanInput" rows="3" required placeholder="Jelaskan kendala pesanan atau menu yang ingin ditukar..." style="width:100%; padding:7px 10px; border:1px solid #d1d5db; border-radius:6px;"></textarea>
            </div>
            <button type="submit" style="padding:8px 12px; border:0; border-radius:6px; background:#e11d48; color:#fff; font-weight:700; cursor:pointer;">
                <i class="fa-solid fa-paper-plane"></i> Kirim Pengajuan
            </button>
        </form>
    `;
}

async function submitReturnRequest(event, orderId) {
    event.preventDefault();
    const jenis = document.getElementById('returnJenisInput')?.value || 'Penukaran Menu';
    const nominal = document.getElementById('returnNominalInput')?.value || '0';
    const alasan = document.getElementById('returnAlasanInput')?.value.trim() || '';

    if (!alasan) {
        alert('Silakan isi alasan pengembalian atau penukaran.');
        return;
    }

    const formData = new FormData();
    formData.append('order_id', orderId);
    formData.append('jenis_pengajuan', jenis);
    formData.append('nominal_penyesuaian', nominal);
    formData.append('alasan', alasan);

    try {
        const response = await fetch('ajukan_pengembalian.php', {
            method: 'POST',
            body: formData,
            credentials: 'same-origin'
        });

        const rawText = await response.text();
        let res = null;
        try {
            res = JSON.parse(rawText);
        } catch (parseErr) {
            alert(`Respons pengajuan bukan JSON (HTTP ${response.status}):\n` + rawText.slice(0, 200));
            return;
        }

        if (!response.ok || res.status !== 'success') {
            alert(res.message || 'Gagal mengirim pengajuan.');
            return;
        }

        alert(res.message || 'Pengajuan berhasil dikirim!');
        document.getElementById('returnAlasanInput').value = '';
    } catch (err) {
        alert('Gagal menghubungi ajukan_pengembalian.php: ' + (err && err.message ? err.message : 'Network error'));
    }
}

async function searchOrderStatus() {
    const inputEl = document.getElementById('statusPhoneInput');
    const resultArea = document.getElementById('statusResultArea');
    const invoiceBox = ensureInvoiceDetailBox();
    const keyword = inputEl ? inputEl.value.trim() : '';

    if (!resultArea) return;
    if (invoiceBox) {
        invoiceBox.style.display = 'none';
        invoiceBox.innerHTML = '';
    }

    if (!keyword) {
        resultArea.style.display = 'block';
        resultArea.innerHTML = '<p style="color:#dc2626; font-size:13px;">Masukkan Nomor HP atau ID Pesanan terlebih dahulu.</p>';
        return;
    }

    resultArea.style.display = 'block';
    resultArea.innerHTML = '<p style="font-size:13px; color:#6b7280;">Mencari data pesanan...</p>';

    try {
        const response = await fetch(`cek_status.php?keyword=${encodeURIComponent(keyword)}`);
        const res = await response.json();

        if (res.status !== 'success' || !Array.isArray(res.data) || res.data.length === 0) {
            lastSearchedOrders = [];
            resultArea.innerHTML = `<p style="color:#dc2626; font-size:13px;">${escapeHtml(res.message || 'Pesanan tidak ditemukan.')}</p>`;
            return;
        }

        lastSearchedOrders = res.data;
        resultArea.innerHTML = res.data.map((order, idx) => `
            <div style="border:1px solid #e5e7eb; border-radius:10px; padding:12px; margin-top:10px; background:#f9fafb; text-align:left; font-size:12px;">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:6px;">
                    <strong style="font-size:13px; color:#111827;">${escapeHtml(order.id)} • ${escapeHtml(order.nama)}</strong>
                    <span style="padding:3px 8px; border-radius:6px; background:#ecfdf5; color:#059669; font-weight:700;">${escapeHtml(order.status)}</span>
                </div>
                <div style="color:#4b5563; margin-bottom:4px;">Tanggal PO: <strong>${escapeHtml(order.tanggal)}</strong> • Total: <strong>${escapeHtml(order.total)}</strong></div>
                <div style="color:#6b7280; margin-bottom:6px;">${escapeHtml(order.detail)}</div>
                ${renderReturnStatusBadge(order)}
                ${renderOrderActionButtons(idx)}
            </div>
        `).join('');
    } catch (err) {
        resultArea.innerHTML = '<p style="color:#dc2626; font-size:13px;">Gagal mengambil status pesanan dari server.</p>';
    }
}

function showOrderInvoice(index) {
    const order = lastSearchedOrders[index];
    const invoiceBox = ensureInvoiceDetailBox();
    if (!order || !invoiceBox) return;

    invoiceBox.style.display = 'block';
    invoiceBox.innerHTML = `
        <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #e5e7eb; padding-bottom:8px; margin-bottom:10px;">
            <div>
                <strong style="font-size:14px; color:#111827;">INVOICE ${escapeHtml(order.id)}</strong>
                <div style="color:#6b7280; font-size:11px;">MAMAH CATERING • Tanggal PO: ${escapeHtml(order.tanggal)}</div>
            </div>
            <span style="padding:4px 8px; border-radius:6px; background:#ecfdf5; color:#059669; font-weight:700;">${escapeHtml(order.status)}</span>
        </div>
        <p style="margin-bottom:4px;"><strong>Pemesan:</strong> ${escapeHtml(order.nama)} (${escapeHtml(order.telepon || '-')})</p>
        <p style="margin-bottom:6px;"><strong>Rincian Pesanan:</strong> ${escapeHtml(order.detail)}</p>
        ${renderReturnStatusBadge(order)}
        <div style="border-top:1px dashed #d1d5db; padding-top:8px; margin-top:8px; display:flex; justify-content:space-between; font-size:13px;">
            <strong>Total Tagihan</strong>
            <strong style="color:#059669;">${escapeHtml(order.total)}</strong>
        </div>
        <div style="margin-top:10px; display:flex; gap:8px; flex-wrap:wrap;">
            <button type="button" onclick="window.print()" style="padding:6px 12px; border:1px solid #d1d5db; border-radius:6px; background:#f9fafb; cursor:pointer; font-size:12px; font-weight:600;">
                <i class="fa-solid fa-print"></i> Cetak / Simpan Invoice
            </button>
            <button type="button" onclick="openReturnForm(${index})" style="padding:6px 12px; border:0; border-radius:6px; background:#e11d48; color:#fff; cursor:pointer; font-size:12px; font-weight:600;">
                <i class="fa-solid fa-rotate-left"></i> Ajukan Retur/Tukar
            </button>
        </div>
    `;
}

function toggleWishlist(item, btnEl) {
    const idx = wishlist.findIndex((w) => w.name === item.name);
    if (idx >= 0) {
        wishlist.splice(idx, 1);
    } else {
        wishlist.push(item);
    }
    saveStateToStorage();
    syncWishlistIcons();
    renderWishlistModal();
}

function syncWishlistIcons() {
    const names = new Set(wishlist.map((w) => w.name));
    document.querySelectorAll('.menu-section .product').forEach((card) => {
        const name = card.querySelector('.product-info h3')?.innerText.trim();
        const icon = card.querySelector('button[onclick*="toggleWishlistFromCard"] i');
        if (!icon || !name) return;
        if (names.has(name)) {
            icon.classList.remove('fa-regular');
            icon.classList.add('fa-solid');
        } else {
            icon.classList.remove('fa-solid');
            icon.classList.add('fa-regular');
        }
    });
}

function openWishlistModal() {
    const modal = document.getElementById('wishlist-modal');
    if (!modal) return;
    renderWishlistModal();
    modal.classList.add('active');
    modal.style.display = 'flex';
}

function closeWishlistModal() {
    const modal = document.getElementById('wishlist-modal');
    if (!modal) return;
    modal.classList.remove('active');
    modal.style.display = 'none';
}

function renderWishlistModal() {
    const container = document.getElementById('wishlistItemsContainer');
    if (!container) return;

    if (wishlist.length === 0) {
        container.innerHTML = '<p style="font-size:13px; color:#6b7280;">Belum ada menu di wishlist.</p>';
        return;
    }

    container.innerHTML = wishlist.map((item, i) => `
        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; padding:8px 0; border-bottom:1px solid #e5e7eb; font-size:13px;">
            <div>
                <strong>${escapeHtml(item.name)}</strong>
                <div style="color:#059669; font-weight:600;">${formatRupiah(item.price)}</div>
            </div>
            <div style="display:flex; gap:6px;">
                <button type="button" onclick="moveWishlistToCart(${i})" style="padding:5px 10px; border:0; border-radius:6px; background:#10b981; color:#fff; cursor:pointer; font-size:12px;">+ Keranjang</button>
                <button type="button" onclick="removeWishlistItem(${i})" style="padding:5px 8px; border:1px solid #fecaca; border-radius:6px; background:#fef2f2; color:#dc2626; cursor:pointer; font-size:12px;">Hapus</button>
            </div>
        </div>
    `).join('');
}

function moveWishlistToCart(index) {
    const item = wishlist[index];
    if (!item) return;
    if (typeof isUserLoggedIn !== 'undefined' && !isUserLoggedIn) {
        alert('Silakan login atau daftar akun terlebih dahulu untuk melakukan pemesanan!');
        window.location.href = 'login.php?redirect=index.php#cart';
        return;
    }
    addToCart(item);
    closeWishlistModal();
    openCart();
}

function removeWishlistItem(index) {
    wishlist.splice(index, 1);
    saveStateToStorage();
    syncWishlistIcons();
    renderWishlistModal();
}

function toggleFaq(btnEl) {
    const item = btnEl.closest('.faq-item');
    if (!item) return;
    item.classList.toggle('open');
}

function filterFaq() {
    const q = (document.getElementById('faqSearchInput')?.value || '').toLowerCase().trim();
    document.querySelectorAll('#faqList .faq-item').forEach((item) => {
        const text = item.innerText.toLowerCase();
        item.style.display = !q || text.includes(q) ? '' : 'none';
    });
}

function openArticleModal(key) {
    const modal = document.getElementById('article-modal');
    if (!modal) return;
    const articles = {
        po: {
            date: '15 November 2026',
            title: 'Panduan Menentukan Waktu PO Acara Kantor & Keluarga',
            content: '<p>Untuk menjaga kualitas bahan segar dan ketepatan produksi, pesanan 200 porsi minimal PO 3 hari, sedangkan pesanan 500 porsi minimal PO 7 hari sebelum hari acara.</p>'
        },
        snack: {
            date: '02 November 2026',
            title: 'Cara Memilih Variasi Snack Box untuk Rapat & Pengajian',
            content: '<p>Kombinasikan makanan ringan gurih, kue manis, dan minuman segar agar tamu tetap nyaman dan variasi rasa seimbang.</p>'
        },
        kualitas: {
            date: '20 Oktober 2026',
            title: 'Standar Kebersihan & Kualitas Bahan Masakan Rumahan',
            content: '<p>Setiap paket dimasak terjadwal dengan bahan baku pilihan, pengecekan porsi, dan pengemasan higienis sebelum pengiriman.</p>'
        }
    };
    const art = articles[key] || articles.po;
    document.getElementById('articleModalDate').innerText = art.date;
    document.getElementById('articleModalTitle').innerText = art.title;
    document.getElementById('articleModalContent').innerHTML = art.content;
    modal.classList.add('active');
    modal.style.display = 'flex';
}

function closeArticleModal() {
    const modal = document.getElementById('article-modal');
    if (!modal) return;
    modal.classList.remove('active');
    modal.style.display = 'none';
}

function closeLegalModal() {
    const modal = document.getElementById('legal-modal');
    if (!modal) return;
    modal.classList.remove('active');
    modal.style.display = 'none';
}

document.addEventListener('DOMContentLoaded', function () {
    loadStateFromStorage();
    initProductActions();
    renderCart();

    const buktiInput = document.getElementById('buktiBayar');
    const namaFileEl = document.getElementById('namaFileBukti');
    if (buktiInput && namaFileEl) {
        buktiInput.addEventListener('change', function () {
            const file = buktiInput.files && buktiInput.files[0];
            namaFileEl.innerText = file ? file.name : 'Belum ada file dipilih';
        });
    }

    const tglInput = document.getElementById('tanggalPesanan');
    if (tglInput) {
        tglInput.addEventListener('change', function () {
            const totalQty = cart.reduce((sum, item) => sum + item.qty, 0);
            validatePoLeadTime(totalQty, tglInput.value);
        });
    }

    if (window.location.hash === '#cart' && typeof isUserLoggedIn !== 'undefined' && isUserLoggedIn) {
        openCart();
    }
});