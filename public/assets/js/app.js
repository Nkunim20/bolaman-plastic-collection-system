/**
 * Bolaman Plastic Collection Management System — Interactive Usability Scripts
 * Implements: Show/Hide Passwords, Live Password Strength & Match, Help Drawer,
 * Keyboard Shortcuts, Live Table Search, Confirmation Modals, Error Prevention
 */
(function () {
    'use strict';

    const EYE_OPEN_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
    const EYE_OFF_SVG  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>';

    // 1. Show / Hide Password Toggle (works on ALL password fields automatically)
    document.querySelectorAll('.password-toggle-btn').forEach(btn => {
        btn.innerHTML = EYE_OPEN_SVG;
        btn.addEventListener('click', function () {
            const targetId = btn.dataset.target;
            const input = targetId ? document.getElementById(targetId) : btn.parentElement.querySelector('input');
            if (!input) return;
            const isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            btn.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
            btn.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
            btn.title = isHidden ? 'Hide password' : 'Show password';
            btn.innerHTML = isHidden ? EYE_OFF_SVG : EYE_OPEN_SVG;
            input.focus();
        });
    });

    // 2. Live Password Strength Meter & Confirm Match (Error Prevention + Feedback)
    const regPw = document.querySelector('[data-pw-strength]');
    if (regPw) {
        const fill = document.getElementById('pwStrengthFill');
        const label = document.getElementById('pwStrengthLabel');
        const chkLen = document.getElementById('pwChkLen');
        const chkCase = document.getElementById('pwChkCase');
        const chkNum = document.getElementById('pwChkNum');
        const confirmInp = document.getElementById('password_confirm');
        const matchMsg = document.getElementById('pwMatchMsg');

        const evaluate = function () {
            const val = regPw.value || '';
            const hasLen = val.length >= 8;
            const hasCase = /[a-z]/.test(val) && /[A-Z]/.test(val);
            const hasNum = /\d/.test(val);
            const hasSpec = /[^A-Za-z0-9]/.test(val);
            const score = (hasLen ? 1 : 0) + (hasCase ? 1 : 0) + (hasNum ? 1 : 0) + (hasSpec ? 1 : 0);

            if (chkLen) chkLen.classList.toggle('met', hasLen);
            if (chkCase) chkCase.classList.toggle('met', hasCase);
            if (chkNum) chkNum.classList.toggle('met', hasNum);

            const colors = ['#e2ebe5', '#dc2626', '#f59e0b', '#0284c7', '#1e7e45'];
            const labels = ['Enter a password', 'Weak — add more characters', 'Fair — mix upper/lower & numbers', 'Good password', 'Strong password'];
            if (fill) {
                fill.style.width = (val.length === 0 ? 0 : Math.max(20, score * 25)) + '%';
                fill.style.background = colors[val.length === 0 ? 0 : score];
            }
            if (label) label.textContent = labels[val.length === 0 ? 0 : score];

            if (confirmInp && matchMsg && confirmInp.value.length > 0) {
                const match = confirmInp.value === val;
                confirmInp.classList.toggle('input-valid', match);
                confirmInp.classList.toggle('input-invalid', !match);
                matchMsg.textContent = match ? 'Passwords match' : 'Passwords do not match yet';
                matchMsg.className = match ? 'field-hint text-success' : 'field-error-msg';
            }
        };

        regPw.addEventListener('input', evaluate);
        if (confirmInp) confirmInp.addEventListener('input', evaluate);
    }

    // 3. One-Click Demo Account Quick-Fill on Login (Recognition Rather Than Recall)
    document.querySelectorAll('.demo-fill-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const idInput = document.getElementById('identity');
            const pwInput = document.getElementById('password');
            if (idInput) idInput.value = btn.dataset.email || '';
            if (pwInput) pwInput.value = btn.dataset.password || 'Bolaman@2026';
            if (idInput) idInput.classList.add('input-valid');
            if (pwInput) pwInput.classList.add('input-valid');
        });
    });

    // 4. Dismissible Alert Banners (User Control & Freedom)
    document.querySelectorAll('.alert-close').forEach(btn => {
        btn.addEventListener('click', () => {
            const alertEl = btn.closest('.alert');
            if (alertEl) alertEl.remove();
        });
    });

    // 5. Mobile Sidebar Drawer with Tap-Outside Backdrop
    const sidebar = document.getElementById('appSidebar');
    const sidebarBackdrop = document.getElementById('sidebarBackdrop');
    const openBtn = document.getElementById('sidebarOpen');
    const closeBtn = document.getElementById('sidebarClose');
    const openSidebar = () => {
        if (sidebar) sidebar.classList.add('open');
        if (sidebarBackdrop) sidebarBackdrop.hidden = false;
    };
    const closeSidebar = () => {
        if (sidebar) sidebar.classList.remove('open');
        if (sidebarBackdrop) sidebarBackdrop.hidden = true;
    };
    if (openBtn) openBtn.addEventListener('click', openSidebar);
    if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
    if (sidebarBackdrop) sidebarBackdrop.addEventListener('click', closeSidebar);

    // 5b. Auto-wrap any bare .table elements inside .table-responsive so no table can ever overflow mobile viewports
    document.querySelectorAll('table.table').forEach(tbl => {
        if (!tbl.closest('.table-responsive')) {
            const wrap = document.createElement('div');
            wrap.className = 'table-responsive';
            tbl.parentNode.insertBefore(wrap, tbl);
            wrap.appendChild(tbl);
        }
    });

    // 6. Contextual Help & Documentation Slide-Over Drawer
    const helpOpen = document.getElementById('helpDrawerOpen');
    const helpClose = document.getElementById('helpDrawerClose');
    const helpBackdrop = document.getElementById('helpDrawerBackdrop');
    if (helpBackdrop && helpOpen) {
        helpOpen.addEventListener('click', () => { helpBackdrop.hidden = false; });
        if (helpClose) helpClose.addEventListener('click', () => { helpBackdrop.hidden = true; });
        helpBackdrop.addEventListener('click', e => {
            if (e.target === helpBackdrop) helpBackdrop.hidden = true;
        });
    }

    // 7. Confirmation Modal + Double-Submit Protection
    const modal = document.getElementById('confirmModal');
    const modalMsg = document.getElementById('confirmModalMessage');
    const modalOk = document.getElementById('confirmModalOk');
    const modalCancel = document.getElementById('confirmModalCancel');
    let pendingForm = null;

    if (modal && modalMsg && modalOk && modalCancel) {
        document.addEventListener('submit', function (e) {
            const form = e.target;
            if (!(form instanceof HTMLFormElement)) return;
            const triggerMsg = form.dataset.confirm || (document.activeElement && document.activeElement.dataset ? document.activeElement.dataset.confirm : '');
            if (triggerMsg && form.dataset.confirmed !== '1') {
                e.preventDefault();
                pendingForm = form;
                modalMsg.textContent = triggerMsg;
                modal.hidden = false;
                modalOk.focus();
                return;
            }
            form.querySelectorAll('button[type="submit"]').forEach(btn => {
                btn.disabled = true;
                if (!btn.dataset.origText) btn.dataset.origText = btn.textContent;
                btn.textContent = 'Processing...';
            });
        });

        modalOk.addEventListener('click', function () {
            if (pendingForm) {
                pendingForm.dataset.confirmed = '1';
                modal.hidden = true;
                pendingForm.submit();
                pendingForm = null;
            }
        });
        modalCancel.addEventListener('click', function () {
            modal.hidden = true;
            pendingForm = null;
        });
    }

    // 8. Global Keyboard Shortcuts (Flexibility & Efficiency: Esc closes modals/drawer, / focuses search)
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            if (modal && !modal.hidden) { modal.hidden = true; pendingForm = null; }
            if (helpBackdrop && !helpBackdrop.hidden) { helpBackdrop.hidden = true; }
            closeSidebar();
        }
        if (e.key === '/' && !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName)) {
            const searchInp = document.querySelector('.table-search-input');
            if (searchInp) {
                e.preventDefault();
                searchInp.focus();
            }
        }
    });

    // 9. Live Client-Side Table Quick Search
    document.querySelectorAll('.table-search-input').forEach(inp => {
        const targetId = inp.dataset.table;
        const table = targetId ? document.getElementById(targetId) : null;
        if (!table) return;
        inp.addEventListener('input', function () {
            const q = inp.value.trim().toLowerCase();
            table.querySelectorAll('tbody tr').forEach(tr => {
                tr.style.display = !q || tr.textContent.toLowerCase().includes(q) ? '' : 'none';
            });
        });
    });

    // 10. Multi-Category Delivery Weighing Dynamic Rows & Live Value Calculator
    const weighForm = document.getElementById('deliveryWeighingForm');
    if (weighForm) {
        const rates = JSON.parse(weighForm.dataset.rates || '{}');
        const rowsContainer = document.getElementById('weighingRows');
        const addBtn = document.getElementById('addWeighingRowBtn');
        const totalWeightEl = document.getElementById('totalWeightPreview');
        const totalValueEl = document.getElementById('totalValuePreview');
        const collectionSelect = document.getElementById('collection_id');
        const collectorSelect = document.getElementById('collector_id');

        if (collectionSelect && collectorSelect) {
            collectionSelect.addEventListener('change', function () {
                const opt = collectionSelect.options[collectionSelect.selectedIndex];
                if (opt && opt.dataset.collector) collectorSelect.value = opt.dataset.collector;
            });
        }

        const recalc = function () {
            let sumW = 0, sumV = 0, currency = 'GHS';
            rowsContainer.querySelectorAll('.weighing-row').forEach(row => {
                const catSel = row.querySelector('.cat-select');
                const wInp = row.querySelector('.weight-input');
                const prev = row.querySelector('.row-value-preview');
                const catId = catSel ? catSel.value : '';
                const w = parseFloat(wInp ? wInp.value : '0') || 0;
                const rInfo = rates[catId];
                const rateVal = rInfo ? parseFloat(rInfo.rate) : 0;
                if (rInfo && rInfo.currency) currency = rInfo.currency;
                const val = w * rateVal;
                sumW += w;
                sumV += val;
                if (prev) prev.textContent = currency + ' ' + val.toFixed(2);
            });
            if (totalWeightEl) totalWeightEl.textContent = sumW.toFixed(2) + ' kg';
            if (totalValueEl) totalValueEl.textContent = currency + ' ' + sumV.toFixed(2);
        };

        if (addBtn && rowsContainer) {
            addBtn.addEventListener('click', function () {
                const firstRow = rowsContainer.querySelector('.weighing-row');
                if (!firstRow) return;
                const clone = firstRow.cloneNode(true);
                clone.querySelectorAll('input').forEach(inp => { inp.value = ''; });
                clone.querySelectorAll('select').forEach(sel => { sel.selectedIndex = 0; });
                const prev = clone.querySelector('.row-value-preview');
                if (prev) prev.textContent = 'GHS 0.00';
                rowsContainer.appendChild(clone);
                recalc();
            });
            rowsContainer.addEventListener('click', function (e) {
                if (e.target && e.target.classList.contains('remove-row-btn')) {
                    if (rowsContainer.querySelectorAll('.weighing-row').length > 1) {
                        e.target.closest('.weighing-row').remove();
                        recalc();
                    }
                }
            });
            rowsContainer.addEventListener('input', recalc);
            rowsContainer.addEventListener('change', recalc);
            recalc();
        }
    }

    // 11. Finance Payment Form — Collector Filter, Select All & Live Subtotal
    const payForm = document.getElementById('financePaymentForm');
    if (payForm) {
        const colSel = document.getElementById('pay_collector_id');
        const table = document.getElementById('unpaidItemsTable');
        const totalEl = document.getElementById('selectedPayTotal');
        const selectAllBtn = document.getElementById('selectAllUnpaidBtn');

        const updatePayPreview = function () {
            let sum = 0;
            payForm.querySelectorAll('.pay-item-cb:checked').forEach(cb => {
                sum += parseFloat(cb.dataset.amount || '0') || 0;
            });
            if (totalEl) totalEl.textContent = 'GHS ' + sum.toFixed(2);
        };

        if (colSel && table) {
            const filterRows = function () {
                const chosen = colSel.value;
                table.querySelectorAll('tbody tr').forEach(tr => {
                    const match = !chosen || tr.dataset.collector === chosen;
                    tr.style.display = match ? '' : 'none';
                    if (!match) {
                        const cb = tr.querySelector('.pay-item-cb');
                        if (cb) cb.checked = false;
                    }
                });
                updatePayPreview();
            };
            colSel.addEventListener('change', filterRows);
            table.addEventListener('change', updatePayPreview);
            if (selectAllBtn) {
                selectAllBtn.addEventListener('click', function () {
                    table.querySelectorAll('tbody tr').forEach(tr => {
                        if (tr.style.display !== 'none') {
                            const cb = tr.querySelector('.pay-item-cb');
                            if (cb) cb.checked = true;
                        }
                    });
                    updatePayPreview();
                });
            }
            filterRows();
        }
    }

    // 12. Dispatch Transfer Over-Stock Live Error Prevention
    const dispatchBatchSel = document.getElementById('dispatch_batch_id');
    const dispatchWeightInp = document.getElementById('dispatched_weight');
    const dispatchHint = document.getElementById('dispatchStockHint');
    if (dispatchBatchSel && dispatchWeightInp) {
        const syncMax = function () {
            const opt = dispatchBatchSel.options[dispatchBatchSel.selectedIndex];
            const avail = opt && opt.dataset.available ? parseFloat(opt.dataset.available) : null;
            if (avail !== null) {
                dispatchWeightInp.max = avail.toFixed(2);
                const val = parseFloat(dispatchWeightInp.value || '0');
                const over = val > avail + 0.001;
                dispatchWeightInp.classList.toggle('input-invalid', over);
                if (dispatchHint) {
                    dispatchHint.textContent = over
                        ? 'Exceeds available stock (' + avail.toFixed(2) + ' kg max). Reduce quantity before dispatching.'
                        : 'Available stock in selected batch: ' + avail.toFixed(2) + ' kg';
                    dispatchHint.className = over ? 'field-error-msg' : 'field-hint';
                }
            }
        };
        dispatchBatchSel.addEventListener('change', syncMax);
        dispatchWeightInp.addEventListener('input', syncMax);
        syncMax();
    }

    // 13. Create User Form — Show Role-Specific Fields
    const roleSelect = document.getElementById('u_role_name');
    if (roleSelect) {
        const toggleRoleFields = function () {
            const role = roleSelect.value;
            document.querySelectorAll('.role-field').forEach(el => {
                el.style.display = el.classList.contains('role-' + role) ? 'flex' : 'none';
            });
        };
        roleSelect.addEventListener('change', toggleRoleFields);
        toggleRoleFields();
    }
})();
