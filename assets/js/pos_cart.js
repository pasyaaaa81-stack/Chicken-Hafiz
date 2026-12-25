let toastTimer = null;

function formatRupiah(angka) {
    return 'Rp ' + Number(angka || 0).toLocaleString('id-ID');
}

function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str == null ? '' : String(str);
    return div.innerHTML;
}

function showToast(message, isError = false) {
    const toast = document.getElementById('posToast');
    if (!toast || !message) return;

    toast.innerHTML = `<i class="fas ${isError ? 'fa-exclamation-circle' : 'fa-check-circle'}"></i><span>${escapeHtml(message)}</span>`;
    toast.classList.toggle('is-error', Boolean(isError));
    toast.classList.add('show');

    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
        toast.classList.remove('show');
    }, 2200);
}

function addToCart(id, btn) {
    if (btn && btn.disabled) return;
    if (btn) btn.disabled = true;

    const body = new URLSearchParams({ action: 'add', id: String(id) });
    fetch('cart_api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString()
    })
        .then(res => res.json())
        .then(data => {
            renderMiniCart(data);
            if (data.message) showToast(data.message, !data.success);
        })
        .catch(() => {
            showToast('Gagal menambahkan menu. Periksa koneksi.', true);
        })
        .finally(() => {
            if (btn && !btn.classList.contains('disabled')) {
                btn.disabled = false;
            }
        });
}

function updateCart(action, id) {
    const body = new URLSearchParams({ action: String(action), id: String(id) });
    fetch('cart_api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString()
    })
        .then(res => res.json())
        .then(data => {
            renderMiniCart(data);
            if (!data.success && data.message) {
                showToast(data.message, true);
            }
        })
        .catch(() => {
            showToast('Gagal memperbarui keranjang.', true);
        });
}

function clearCart() {
    const body = new URLSearchParams({ action: 'clear' });
    fetch('cart_api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString()
    })
        .then(res => res.json())
        .then(data => {
            renderMiniCart(data);
            if (data.message) showToast(data.message, false);
        })
        .catch(() => {
            showToast('Gagal mengosongkan keranjang.', true);
        });
}

function triggerPop(el) {
    if (!el) return;
    el.classList.remove('pop-bump');
    void el.offsetWidth;
    el.classList.add('pop-bump');
}

function renderMiniCart(data) {
    if (!data) return;
    const count = Number(data.cart_count || 0);
    const total = Number(data.total || 0);
    const items = Array.isArray(data.items) ? data.items : [];

    // 1. Update right-side panel items
    const container = document.getElementById('miniCartItems');
    const footer = document.getElementById('miniCartFooter');
    const clearBtn = document.getElementById('miniCartClearBtn');
    const countPill = document.getElementById('miniCartCountPill');
    const totalEl = document.getElementById('miniCartTotal');

    if (countPill) {
        countPill.textContent = count;
        triggerPop(countPill);
    }
    if (totalEl) {
        totalEl.textContent = formatRupiah(total);
        triggerPop(totalEl);
    }
    if (clearBtn) clearBtn.style.display = count > 0 ? '' : 'none';
    if (footer) footer.style.display = count > 0 ? '' : 'none';

    if (container) {
        if (items.length === 0) {
            container.innerHTML = `
                <div class="mini-cart-empty">
                    <i class="fas fa-receipt"></i>
                    <p>Belum ada pesanan</p>
                    <span>Klik tombol "+ Tambah" pada menu untuk mulai mencatat pesanan.</span>
                </div>`;
        } else {
            container.innerHTML = items.map(item => `
                <div class="mini-cart-item">
                    <div class="mini-cart-item-info">
                        <div class="mini-cart-item-name">${escapeHtml(item.nama_menu)}</div>
                        <div class="mini-cart-item-sub">${formatRupiah(item.subtotal)}</div>
                    </div>
                    <div class="mini-cart-qty">
                        <button type="button" class="mini-qty-btn minus" onclick="updateCart('minus', ${Number(item.id)})"><i class="fas fa-minus"></i></button>
                        <span class="mini-qty-val">${Number(item.qty)}</span>
                        <button type="button" class="mini-qty-btn plus" onclick="updateCart('add', ${Number(item.id)})"><i class="fas fa-plus"></i></button>
                    </div>
                </div>
            `).join('');
        }
    }

    // 2. Sync inline Qty controls (- qty +) & badges on every menu card
    const qtyMap = {};
    items.forEach(item => {
        qtyMap[Number(item.id)] = Number(item.qty);
    });

    document.querySelectorAll('.menu-item[data-menu-id]').forEach(card => {
        if (card.classList.contains('is-habis')) return;

        const menuId = Number(card.getAttribute('data-menu-id'));
        const qty = qtyMap[menuId] || 0;

        card.classList.toggle('in-cart', qty > 0);

        const badge = document.getElementById('cardBadge-' + menuId);
        if (badge) {
            const prevVal = Number(badge.textContent || 0);
            badge.style.display = qty > 0 ? 'flex' : 'none';
            badge.textContent = qty > 0 ? String(qty) : '0';
            if (qty > 0 && qty !== prevVal) {
                triggerPop(badge);
            }
        }

        const actionWrap = document.getElementById('cardAction-' + menuId);
        if (actionWrap) {
            if (qty > 0) {
                actionWrap.innerHTML = `
                    <div class="card-qty-control">
                        <button type="button" class="card-qty-btn minus" onclick="updateCart('minus', ${menuId})" aria-label="Kurangi"><i class="fas fa-minus"></i></button>
                        <span class="card-qty-num">${qty}</span>
                        <button type="button" class="card-qty-btn plus" onclick="updateCart('add', ${menuId})" aria-label="Tambah"><i class="fas fa-plus"></i></button>
                    </div>`;
            } else {
                actionWrap.innerHTML = `
                    <button type="button" class="menu-add-btn" onclick="addToCart(${menuId}, this)">
                        <i class="fas fa-plus"></i> Tambah
                    </button>`;
            }
        }
    });

    // 3. Update sidebar Order Ticket link
    const sidebarLink = document.getElementById('sidebarOrderLink');
    if (sidebarLink) {
        sidebarLink.innerHTML = `<i class="fas fa-receipt"></i> Order Ticket${count > 0 ? ' (' + count + ')' : ''}`;
    }

    // 4. Update desktop header Lihat Pesanan button
    const headerCartBtn = document.getElementById('headerCartBtn');
    if (headerCartBtn) {
        headerCartBtn.innerHTML = `<i class="fas fa-shopping-cart"></i> Lihat Pesanan${count > 0 ? ' (' + count + ')' : ''}`;
    }

    // 5. Update mobile topbar counter
    const mobileTopCount = document.getElementById('mobileTopCartCount');
    if (mobileTopCount) {
        mobileTopCount.textContent = count;
    }

    // 6. Update mobile bottom-nav badge
    const bottomNavCart = document.getElementById('bottomNavOrderLink');
    if (bottomNavCart) {
        let badge = bottomNavCart.querySelector('.nav-badge');
        if (count > 0) {
            if (!badge) {
                badge = document.createElement('span');
                badge.className = 'nav-badge';
                bottomNavCart.appendChild(badge);
            }
            badge.textContent = count;
        } else if (badge) {
            badge.remove();
        }
    }

    // 7. Update mobile floating bar
    const floatingBar = document.getElementById('posFloatingCart');
    const floatingCount = document.getElementById('floatingCartCount');
    const floatingTotal = document.getElementById('floatingCartTotal');
    if (floatingBar) {
        floatingBar.classList.toggle('is-hidden', count === 0);
    }
    if (floatingCount) {
        floatingCount.textContent = `${count} item dipilih`;
    }
    if (floatingTotal) {
        floatingTotal.textContent = formatRupiah(total);
    }
}
