'use strict';

const API_URL = '/api';
const THEME_KEY = 'kas_harian_theme';

const CATEGORIES_BY_TYPE = {
  expense: ['Makanan', 'Transportasi', 'Belanja', 'Tagihan', 'Kesehatan', 'Lainnya'],
  income: ['Gaji', 'Freelance', 'Bonus', 'Hadiah', 'Lainnya'],
};

const FIELD_IDS = ['type', 'title', 'amount', 'category', 'transaction_date', 'notes'];

const currencyFormatter = new Intl.NumberFormat('id-ID', {
  style: 'currency',
  currency: 'IDR',
  maximumFractionDigits: 0,
});

const dateHeadingFormatter = new Intl.DateTimeFormat('id-ID', {
  weekday: 'long',
  day: 'numeric',
  month: 'long',
  year: 'numeric',
});

const state = {
  transactions: [],
  editingId: null,
  deletingItem: null,
  lastHighlightedId: null,
  isSubmitting: false,
  isDeleting: false,
  triggerDeleteButton: null,
  page: 1,
  lastPage: 1,
  total: 0,
};

const dom = {
  themeToggle: document.getElementById('theme-toggle'),
  summaryBalance: document.getElementById('summary-balance'),
  summaryCount: document.getElementById('summary-count'),
  summaryIncome: document.getElementById('summary-income'),
  summaryExpense: document.getElementById('summary-expense'),
  formHeading: document.getElementById('form-heading'),
  cancelEditTop: document.getElementById('cancel-edit-top'),
  cancelEditBtn: document.getElementById('cancel-edit-btn'),
  formAlert: document.getElementById('form-alert'),
  form: document.getElementById('transaction-form'),
  titleInput: document.getElementById('title'),
  amountInput: document.getElementById('amount'),
  dateInput: document.getElementById('transaction_date'),
  categorySelect: document.getElementById('category'),
  notesInput: document.getElementById('notes'),
  submitBtn: document.getElementById('submit-btn'),
  refreshBtn: document.getElementById('refresh-btn'),
  retryBtn: document.getElementById('retry-btn'),
  focusFormBtn: document.getElementById('focus-form-btn'),
  toast: document.getElementById('status-toast'),
  loadingState: document.getElementById('loading-state'),
  errorState: document.getElementById('error-state'),
  errorStateTitle: document.getElementById('error-state-title'),
  errorStateText: document.getElementById('error-state-text'),
  emptyState: document.getElementById('empty-state'),
  listContainer: document.getElementById('transactions-list'),
  pagination: document.getElementById('pagination'),
  paginationInfo: document.getElementById('pagination-info'),
  prevPageBtn: document.getElementById('prev-page-btn'),
  nextPageBtn: document.getElementById('next-page-btn'),
  deleteDialog: document.getElementById('delete-dialog'),
  deleteSummary: document.getElementById('delete-dialog-summary'),
  deleteError: document.getElementById('delete-dialog-error'),
  confirmCancelBtn: document.getElementById('confirm-cancel-btn'),
  confirmDeleteBtn: document.getElementById('confirm-delete-btn'),
};

function getTodayIso() {
  const now = new Date();
  const year = now.getFullYear();
  const month = String(now.getMonth() + 1).padStart(2, '0');
  const day = String(now.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

function getSelectedType() {
  const checked = dom.form.querySelector('input[name="type"]:checked');
  return checked ? checked.value : 'expense';
}

function setSelectedType(type) {
  const target = dom.form.querySelector(`input[name="type"][value="${type}"]`);
  if (target) {
    target.checked = true;
  }
}

function formatRupiah(amount) {
  return currencyFormatter.format(Number(amount) || 0);
}

function formatDateHeading(isoDate) {
  const parts = String(isoDate).split('-').map(Number);
  if (parts.length !== 3 || parts.some(Number.isNaN)) {
    return isoDate;
  }
  const dateObj = new Date(parts[0], parts[1] - 1, parts[2]);
  const formatted = dateHeadingFormatter.format(dateObj);
  if (isoDate === getTodayIso()) {
    return `${formatted} (Hari ini)`;
  }
  return formatted;
}

function populateCategories(type, preferredValue = '') {
  const categories = CATEGORIES_BY_TYPE[type] || CATEGORIES_BY_TYPE.expense;
  const previous = preferredValue || dom.categorySelect.value;

  dom.categorySelect.replaceChildren();
  for (const cat of categories) {
    const option = document.createElement('option');
    option.value = cat;
    option.textContent = cat;
    dom.categorySelect.appendChild(option);
  }

  if (categories.includes(previous)) {
    dom.categorySelect.value = previous;
  } else {
    dom.categorySelect.value = categories[0];
  }
}

function applyTheme(theme) {
  const isDark = theme === 'dark';
  if (isDark) {
    document.documentElement.setAttribute('data-theme', 'dark');
  } else {
    document.documentElement.removeAttribute('data-theme');
  }
  dom.themeToggle.setAttribute('aria-pressed', String(isDark));
  dom.themeToggle.setAttribute(
    'aria-label',
    isDark ? 'Aktifkan tema terang' : 'Aktifkan tema gelap'
  );
  dom.themeToggle.setAttribute('title', isDark ? 'Tema terang' : 'Tema gelap');
}

function initTheme() {
  let saved = 'light';
  try {
    const stored = window.localStorage.getItem(THEME_KEY);
    if (stored === 'dark' || stored === 'light') {
      saved = stored;
    }
  } catch {
    saved = 'light';
  }
  applyTheme(saved);
}

function toggleTheme() {
  const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
  const next = isDark ? 'light' : 'dark';
  applyTheme(next);
  try {
    window.localStorage.setItem(THEME_KEY, next);
  } catch {
    // Ignore storage errors in restricted browsing modes.
  }
}

function showToast(message) {
  dom.toast.textContent = message;
  dom.toast.hidden = false;
}

function clearToast() {
  dom.toast.textContent = '';
  dom.toast.hidden = true;
}

function clearFormErrors() {
  dom.formAlert.hidden = true;
  dom.formAlert.textContent = '';

  for (const field of FIELD_IDS) {
    const errorEl = document.getElementById(`error-${field}`);
    if (errorEl) {
      errorEl.textContent = '';
      errorEl.hidden = true;
    }
    const inputEl = document.getElementById(field);
    if (inputEl) {
      inputEl.removeAttribute('aria-invalid');
    }
  }
}

function showFieldErrors(errors, fallbackMessage = '') {
  clearFormErrors();
  let hasFieldError = false;
  let firstInvalid = null;

  if (errors && typeof errors === 'object') {
    for (const field of FIELD_IDS) {
      const messages = errors[field];
      if (!Array.isArray(messages) || messages.length === 0) {
        continue;
      }
      hasFieldError = true;
      const errorEl = document.getElementById(`error-${field}`);
      if (errorEl) {
        errorEl.textContent = messages[0];
        errorEl.hidden = false;
      }
      const inputEl = document.getElementById(field);
      if (inputEl) {
        inputEl.setAttribute('aria-invalid', 'true');
        if (!firstInvalid) {
          firstInvalid = inputEl;
        }
      }
    }
  }

  if (fallbackMessage || !hasFieldError) {
    dom.formAlert.textContent = fallbackMessage || 'Periksa kembali data yang kamu isi.';
    dom.formAlert.hidden = false;
  }

  if (firstInvalid) {
    firstInvalid.focus();
  }
}

function getApiErrorMessage(result, fallbackMessage) {
  if (result?.status === 415) {
    return 'Format permintaan tidak didukung.';
  }
  return result?.data?.message || fallbackMessage;
}

function setViewState(mode, errorTitle = '', errorMessage = '') {
  dom.loadingState.hidden = mode !== 'loading';
  dom.errorState.hidden = mode !== 'error';
  dom.emptyState.hidden = mode !== 'empty';
  dom.listContainer.hidden = mode !== 'list';

  if (mode !== 'list') {
    dom.pagination.hidden = true;
  }

  if (mode === 'error') {
    dom.errorStateTitle.textContent = errorTitle || 'Gagal memuat transaksi';
    dom.errorStateText.textContent =
      errorMessage || 'Pastikan server API berjalan lalu coba lagi.';
  }
}

function renderPagination(meta) {
  const currentPage = Number(meta?.current_page) || 1;
  const lastPage = Number(meta?.last_page) || 1;
  const total = Number(meta?.total) || 0;

  state.page = currentPage;
  state.lastPage = lastPage;
  state.total = total;

  dom.pagination.hidden = lastPage <= 1;
  dom.prevPageBtn.disabled = currentPage <= 1;
  dom.nextPageBtn.disabled = currentPage >= lastPage;
  dom.paginationInfo.textContent = `Halaman ${currentPage} dari ${lastPage} (${total} transaksi)`;
}

function renderSummary(summary) {
  const totalIncome = Number(summary?.total_income) || 0;
  const totalExpense = Number(summary?.total_expense) || 0;
  const balance = Number(summary?.balance) || totalIncome - totalExpense;
  const count = Number(summary?.count) || 0;

  dom.summaryBalance.classList.remove('is-positive', 'is-negative');
  if (balance > 0) {
    dom.summaryBalance.classList.add('is-positive');
    dom.summaryBalance.textContent = `+${formatRupiah(balance)}`;
  } else if (balance < 0) {
    dom.summaryBalance.classList.add('is-negative');
    dom.summaryBalance.textContent = `-${formatRupiah(Math.abs(balance))}`;
  } else {
    dom.summaryBalance.textContent = formatRupiah(0);
  }

  dom.summaryIncome.textContent = `+${formatRupiah(totalIncome)}`;
  dom.summaryExpense.textContent = `-${formatRupiah(totalExpense)}`;
  dom.summaryCount.textContent =
    count === 0
      ? 'Belum ada transaksi tersimpan'
      : `Dihitung dari ${count} transaksi tersimpan`;
}

function groupByDate(transactions) {
  const groups = [];
  const map = new Map();

  for (const item of transactions) {
    const key = String(item.transaction_date).slice(0, 10);
    if (!map.has(key)) {
      const group = { date: key, items: [], net: 0 };
      map.set(key, group);
      groups.push(group);
    }
    const group = map.get(key);
    group.items.push(item);
    const amount = Number(item.amount) || 0;
    group.net += item.type === 'income' ? amount : -amount;
  }

  return groups;
}

function renderTransactions(transactions) {
  dom.listContainer.replaceChildren();

  if (transactions.length === 0) {
    setViewState('empty');
    return;
  }

  const groups = groupByDate(transactions);
  const fragment = document.createDocumentFragment();

  for (const group of groups) {
    const section = document.createElement('section');
    section.className = 'date-group';

    const header = document.createElement('div');
    header.className = 'date-group-header';

    const heading = document.createElement('h3');
    heading.className = 'date-group-title';
    heading.textContent = formatDateHeading(group.date);

    const net = document.createElement('p');
    net.className = 'date-group-net';
    if (group.net > 0) {
      net.classList.add('is-positive');
      net.textContent = `Selisih hari: +${formatRupiah(group.net)}`;
    } else if (group.net < 0) {
      net.classList.add('is-negative');
      net.textContent = `Selisih hari: -${formatRupiah(Math.abs(group.net))}`;
    } else {
      net.textContent = `Selisih hari: ${formatRupiah(0)}`;
    }

    header.append(heading, net);
    section.appendChild(header);

    const ul = document.createElement('ul');
    ul.className = 'tx-list';

    for (const item of group.items) {
      const isIncome = item.type === 'income';
      const li = document.createElement('li');
      li.className = 'tx-row';
      if (item.id === state.lastHighlightedId) {
        li.classList.add('is-recent');
      }

      const main = document.createElement('div');
      main.className = 'tx-main';

      const titleLine = document.createElement('div');
      titleLine.className = 'tx-title-line';

      const title = document.createElement('p');
      title.className = 'tx-title';
      title.textContent = item.title;

      const kind = document.createElement('span');
      kind.className = `tx-kind ${isIncome ? 'tx-kind-income' : 'tx-kind-expense'}`;
      kind.textContent = isIncome ? 'Masuk' : 'Keluar';

      titleLine.append(title, kind);
      main.appendChild(titleLine);

      const meta = document.createElement('p');
      meta.className = 'tx-meta';
      meta.textContent = item.category;
      main.appendChild(meta);

      if (item.notes) {
        const notes = document.createElement('p');
        notes.className = 'tx-notes';
        notes.textContent = item.notes;
        main.appendChild(notes);
      }

      const side = document.createElement('div');
      side.className = 'tx-side';

      const amount = document.createElement('p');
      amount.className = `tx-amount ${isIncome ? 'tx-amount-income' : 'tx-amount-expense'}`;
      amount.textContent = `${isIncome ? '+' : '-'}${formatRupiah(item.amount)}`;

      const actions = document.createElement('div');
      actions.className = 'tx-actions';

      const editBtn = document.createElement('button');
      editBtn.type = 'button';
      editBtn.className = 'btn btn-secondary btn-row';
      editBtn.textContent = 'Ubah';
      editBtn.setAttribute('aria-label', `Ubah transaksi ${item.title}`);
      editBtn.addEventListener('click', () => startEdit(item.id));

      const deleteBtn = document.createElement('button');
      deleteBtn.type = 'button';
      deleteBtn.className = 'btn btn-secondary btn-row btn-row-delete';
      deleteBtn.textContent = 'Hapus';
      deleteBtn.setAttribute('aria-label', `Hapus transaksi ${item.title}`);
      deleteBtn.addEventListener('click', () => openDeleteDialog(item, deleteBtn));

      actions.append(editBtn, deleteBtn);
      side.append(amount, actions);
      li.append(main, side);
      ul.appendChild(li);
    }

    section.appendChild(ul);
    fragment.appendChild(section);
  }

  dom.listContainer.appendChild(fragment);
  setViewState('list');
}

async function apiRequest(path, options = {}) {
  const headers = {
    Accept: 'application/json',
    ...options.headers,
  };

  if (options.body) {
    headers['Content-Type'] = 'application/json';
  }

  const response = await fetch(`${API_URL}${path}`, {
    ...options,
    headers,
  });

  if (response.status === 204) {
    return { ok: true, status: 204, data: null };
  }

  let data = null;
  try {
    data = await response.json();
  } catch {
    data = null;
  }

  return { ok: response.ok, status: response.status, data };
}

async function loadTransactions(page = state.page) {
  const targetPage = Math.max(1, Number(page) || 1);
  setViewState('loading');
  dom.refreshBtn.disabled = true;

  try {
    const result = await apiRequest(`/transactions?page=${targetPage}`);
    if (!result.ok) {
      setViewState(
        'error',
        `Server mengembalikan status ${result.status}`,
        getApiErrorMessage(result, 'Terjadi masalah pada API saat mengambil data transaksi.')
      );
      return;
    }

    const items = Array.isArray(result.data?.data) ? result.data.data : [];
    state.transactions = items;
    renderSummary(result.data?.summary);
    renderTransactions(items);
    renderPagination(result.data?.meta);
  } catch {
    setViewState(
      'error',
      'Tidak dapat terhubung ke server API',
      'Pastikan server API berjalan dan konfigurasi proxy API sudah benar.'
    );
  } finally {
    dom.refreshBtn.disabled = false;
  }
}

function resetForm() {
  state.editingId = null;
  clearFormErrors();
  setSelectedType('expense');
  populateCategories('expense', 'Makanan');
  dom.titleInput.value = '';
  dom.amountInput.value = '';
  dom.dateInput.value = getTodayIso();
  dom.notesInput.value = '';
  dom.formHeading.textContent = 'Catat transaksi baru';
  dom.submitBtn.textContent = 'Simpan transaksi';
  dom.cancelEditTop.hidden = true;
  dom.cancelEditBtn.hidden = true;
}

async function startEdit(id) {
  clearFormErrors();
  clearToast();

  try {
    const result = await apiRequest(`/transactions/${id}`);
    if (!result.ok || !result.data?.data) {
      showToast(getApiErrorMessage(result, 'Gagal memuat detail transaksi untuk diubah.'));
      return;
    }

    const item = result.data.data;
    state.editingId = item.id;
    setSelectedType(item.type);
    populateCategories(item.type, item.category);
    dom.titleInput.value = item.title;
    dom.amountInput.value = String(item.amount);
    dom.dateInput.value = String(item.transaction_date).slice(0, 10);
    dom.notesInput.value = item.notes || '';
    dom.formHeading.textContent = 'Ubah transaksi';
    dom.submitBtn.textContent = 'Simpan perubahan';
    dom.cancelEditTop.hidden = false;
    dom.cancelEditBtn.hidden = false;
    dom.titleInput.focus();
  } catch {
    showToast('Tidak dapat menghubungi server untuk memuat detail transaksi.');
  }
}

function validateClientPayload(payload) {
  const errors = {};

  if (payload.type !== 'income' && payload.type !== 'expense') {
    errors.type = ['Pilih jenis transaksi: pemasukan atau pengeluaran.'];
  }

  if (!payload.title) {
    errors.title = ['Judul transaksi wajib diisi.'];
  } else if (payload.title.length > 200) {
    errors.title = ['Judul transaksi maksimal 200 karakter.'];
  }

  const rawAmount = dom.amountInput.value.trim();
  if (!rawAmount) {
    errors.amount = ['Nominal wajib diisi.'];
  } else if (!/^\d+$/.test(rawAmount) || Number(rawAmount) < 1) {
    errors.amount = ['Nominal harus berupa angka bulat minimal 1.'];
  } else if (Number(rawAmount) > 999999999999) {
    errors.amount = ['Nominal terlalu besar.'];
  }

  if (!payload.category) {
    errors.category = ['Kategori wajib dipilih.'];
  }

  if (!payload.transaction_date) {
    errors.transaction_date = ['Tanggal transaksi wajib diisi.'];
  }

  if (payload.notes && payload.notes.length > 2000) {
    errors.notes = ['Catatan tambahan maksimal 2000 karakter.'];
  }

  return errors;
}

async function handleFormSubmit(event) {
  event.preventDefault();
  if (state.isSubmitting) {
    return;
  }

  clearFormErrors();
  clearToast();

  const rawAmount = dom.amountInput.value.trim();
  const payload = {
    type: getSelectedType(),
    title: dom.titleInput.value.trim(),
    amount: /^\d+$/.test(rawAmount) ? Number(rawAmount) : rawAmount,
    category: dom.categorySelect.value,
    transaction_date: dom.dateInput.value,
    notes: dom.notesInput.value.trim() || null,
  };

  const clientErrors = validateClientPayload(payload);
  if (Object.keys(clientErrors).length > 0) {
    showFieldErrors(clientErrors, 'Lengkapi kolom yang ditandai sebelum menyimpan.');
    return;
  }

  state.isSubmitting = true;
  dom.submitBtn.disabled = true;
  const isEditing = state.editingId !== null;
  dom.submitBtn.textContent = isEditing ? 'Menyimpan perubahan...' : 'Menyimpan...';

  try {
    const path = isEditing ? `/transactions/${state.editingId}` : '/transactions';
    const method = isEditing ? 'PUT' : 'POST';
    const result = await apiRequest(path, {
      method,
      body: JSON.stringify(payload),
    });

    if (result.status === 422) {
      showFieldErrors(
        result.data?.errors,
        result.data?.message || 'Validasi gagal. Periksa kembali kolom yang ditandai.'
      );
      return;
    }

    if (!result.ok) {
      showFieldErrors(null, getApiErrorMessage(result, `Gagal menyimpan (status ${result.status}).`));
      return;
    }

    const savedId = result.data?.id ?? result.data?.data?.id ?? null;
    state.lastHighlightedId = savedId;
    if (!isEditing) {
      state.page = 1;
    }
    resetForm();
    await loadTransactions(state.page);
    showToast(isEditing ? 'Perubahan transaksi tersimpan.' : 'Transaksi baru tersimpan.');
  } catch {
    showFieldErrors(
      null,
      'Tidak dapat menghubungi server API. Pastikan backend aktif.'
    );
  } finally {
    state.isSubmitting = false;
    dom.submitBtn.disabled = false;
    dom.submitBtn.textContent = state.editingId !== null ? 'Simpan perubahan' : 'Simpan transaksi';
  }
}

function openDeleteDialog(item, triggerButton) {
  state.deletingItem = item;
  state.triggerDeleteButton = triggerButton;
  dom.deleteError.hidden = true;
  dom.deleteError.textContent = '';

  const sign = item.type === 'income' ? '+' : '-';
  dom.deleteSummary.textContent = `${item.title} (${sign}${formatRupiah(item.amount)})`;

  if (typeof dom.deleteDialog.showModal === 'function') {
    dom.deleteDialog.showModal();
  } else {
    dom.deleteDialog.setAttribute('open', '');
  }
  dom.confirmCancelBtn.focus();
}

function closeDeleteDialog() {
  if (typeof dom.deleteDialog.close === 'function' && dom.deleteDialog.open) {
    dom.deleteDialog.close();
  } else {
    dom.deleteDialog.removeAttribute('open');
  }
  const restoreTarget = state.triggerDeleteButton;
  state.deletingItem = null;
  state.triggerDeleteButton = null;
  if (restoreTarget && document.body.contains(restoreTarget)) {
    restoreTarget.focus();
  }
}

async function confirmDelete() {
  if (!state.deletingItem || state.isDeleting) {
    return;
  }

  state.isDeleting = true;
  dom.confirmDeleteBtn.disabled = true;
  dom.confirmDeleteBtn.textContent = 'Menghapus...';
  dom.deleteError.hidden = true;

  const targetId = state.deletingItem.id;

  try {
    const result = await apiRequest(`/transactions/${targetId}`, { method: 'DELETE' });
    if (!result.ok) {
      dom.deleteError.textContent = getApiErrorMessage(result, 'Gagal menghapus transaksi.');
      dom.deleteError.hidden = false;
      return;
    }

    if (state.editingId === targetId) {
      resetForm();
    }
    state.triggerDeleteButton = null;
    closeDeleteDialog();
    if (state.transactions.length === 1 && state.page > 1) {
      state.page -= 1;
    }
    await loadTransactions(state.page);
    showToast('Transaksi dihapus.');
  } catch {
    dom.deleteError.textContent = 'Tidak dapat terhubung ke server untuk menghapus transaksi.';
    dom.deleteError.hidden = false;
  } finally {
    state.isDeleting = false;
    dom.confirmDeleteBtn.disabled = false;
    dom.confirmDeleteBtn.textContent = 'Ya, hapus transaksi';
  }
}

function bindEvents() {
  dom.themeToggle.addEventListener('click', toggleTheme);

  const typeRadios = dom.form.querySelectorAll('input[name="type"]');
  for (const radio of typeRadios) {
    radio.addEventListener('change', () => {
      populateCategories(getSelectedType());
    });
  }

  dom.form.addEventListener('submit', handleFormSubmit);
  dom.cancelEditTop.addEventListener('click', resetForm);
  dom.cancelEditBtn.addEventListener('click', resetForm);
  dom.refreshBtn.addEventListener('click', () => {
    clearToast();
    loadTransactions(state.page);
  });
  dom.retryBtn.addEventListener('click', () => {
    clearToast();
    loadTransactions(state.page);
  });
  dom.prevPageBtn.addEventListener('click', () => {
    if (state.page > 1) {
      clearToast();
      loadTransactions(state.page - 1);
    }
  });
  dom.nextPageBtn.addEventListener('click', () => {
    if (state.page < state.lastPage) {
      clearToast();
      loadTransactions(state.page + 1);
    }
  });
  dom.focusFormBtn.addEventListener('click', () => {
    dom.titleInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
    dom.titleInput.focus();
  });

  dom.confirmCancelBtn.addEventListener('click', closeDeleteDialog);
  dom.confirmDeleteBtn.addEventListener('click', confirmDelete);
  dom.deleteDialog.addEventListener('cancel', (event) => {
    event.preventDefault();
    closeDeleteDialog();
  });
}

initTheme();
resetForm();
bindEvents();
loadTransactions();
