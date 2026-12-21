const API_URL = '/api/cart.php';

function getCsrfToken() {
  return document.querySelector('meta[name="csrf-token"]')?.content || '';
}

function showAlert(message, isError = false) {
  const el = document.getElementById('cart-alert');
  if (!el) return;
  el.textContent = message;
  el.dataset.type = isError ? 'error' : 'success';
  el.hidden = !message;
}

async function callCartApi(payload) {
  const res = await fetch(API_URL, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'X-CSRF-Token': getCsrfToken(),
    },
    body: JSON.stringify(payload),
  });

  let data;
  try {
    data = await res.json();
  } catch {
    throw new Error('Server returned an invalid JSON response.');
  }

  if (!res.ok || !data.ok) {
    throw new Error(data.error || `Request failed (${res.status}).`);
  }

  return data;
}

function renderCart(cart) {
  const badge = document.getElementById('cart-badge');
  const list = document.getElementById('cart-items');
  const summary = document.getElementById('cart-summary');
  const subtotalEl = document.getElementById('cart-subtotal');

  if (badge) badge.textContent = String(cart.item_count);
  if (!list) return;

  if (!cart.items.length) {
    list.innerHTML = '<p>Your Borneo Basket cart is empty.</p>';
    if (summary) summary.hidden = true;
    return;
  }

  list.innerHTML = cart.items.map((item) => `
    <div class="cart-row" data-product-id="${item.product_id}">
      <span>${escapeHtml(item.name)} (${escapeHtml(item.ethnic_group)})</span>
      <span>RM ${item.price.toFixed(2)}</span>
      <input
        type="number"
        class="cart-qty-input"
        min="1"
        max="${Math.min(item.stock, 10)}"
        value="${item.quantity}"
        aria-label="Quantity for ${escapeHtml(item.name)}"
      >
      <span>RM ${item.line_total.toFixed(2)}</span>
      <button type="button" class="cart-remove-btn">Remove</button>
    </div>
  `).join('');

  if (subtotalEl) subtotalEl.textContent = cart.subtotal.toFixed(2);
  if (summary) summary.hidden = false;
}

function escapeHtml(str) {
  return String(str)
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;');
}

async function loadInitialCart() {
  if (!document.getElementById('cart-items') && !document.getElementById('cart-badge')) return;
  try {
    const res = await fetch(API_URL);
    const data = await res.json();
    if (res.ok && data.ok) renderCart(data.cart);
  } catch (err) {
    showAlert(err.message || 'Could not load cart.', true);
  }
}

document.addEventListener('click', async (e) => {
  const addBtn = e.target.closest('[data-cart-add]');
  if (addBtn) {
    const productId = Number(addBtn.dataset.cartAdd);
    const qtyInput = document.querySelector(`[data-qty-for="${productId}"]`);
    const quantity = qtyInput ? Number(qtyInput.value) : 1;

    try {
      const data = await callCartApi({ action: 'add', product_id: productId, quantity });
      renderCart(data.cart);
      showAlert(data.message, false);
    } catch (err) {
      showAlert(err.message, true);
    }
    return;
  }

  const removeBtn = e.target.closest('.cart-remove-btn');
  if (removeBtn) {
    const row = removeBtn.closest('.cart-row');
    const productId = Number(row?.dataset.productId);
    try {
      const data = await callCartApi({ action: 'remove', product_id: productId });
      renderCart(data.cart);
      showAlert(data.message, false);
    } catch (err) {
      showAlert(err.message, true);
    }
  }
});

document.addEventListener('change', async (e) => {
  const input = e.target.closest('.cart-qty-input');
  if (!input) return;
  const row = input.closest('.cart-row');
  const productId = Number(row?.dataset.productId);
  const quantity = Number(input.value);

  try {
    const data = await callCartApi({ action: 'update', product_id: productId, quantity });
    renderCart(data.cart);
    showAlert(data.message, false);
  } catch (err) {
    showAlert(err.message, true);
    loadInitialCart(); // Re-sync DOM with server truth on rejection
  }
});

loadInitialCart();
