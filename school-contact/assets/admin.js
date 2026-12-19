(() => {
  const admin = document.querySelector('.sc21-admin');
  const table = document.querySelector('.sc21-staff-table');
  const search = document.querySelector('#sc21-search');
  const form = document.querySelector('.sc21-staff-filters');
  const category = document.querySelector('#sc21-category-filter');
  const availabilitySelect = document.querySelector('#sc21-availability');
  const count = document.querySelector('.sc21-results-count');
  const clear = document.querySelector('.sc21-clear-filters');
  const editor = document.querySelector('.sc21-staff-editor');
  const stateScope = admin?.dataset.sc21StateScope || '';
  const stateKey = stateScope ? `sc21StaffUiState:v1:${window.location.origin}${window.location.pathname}:${stateScope}` : '';
  const transferAge = 15 * 60 * 1000;
  const sortKeys = ['name', 'category', 'details', 'email', 'availability'];
  const uuidPattern = /^[a-f0-9-]{36}$/i;
  let workflow = null;
  let editorProtection = null;
  const isWordPressEmail = (value) => {
    const email = String(value || '').trim();
    const at = email.indexOf('@');
    if (email.length < 6 || at < 1 || email.indexOf('@', at + 1) !== -1) return false;
    const local = email.slice(0, at); const domain = email.slice(at + 1);
    if (!/^[a-z0-9!#$%&'*+/=?^_`{|}~-]+(?:\.[a-z0-9!#$%&'*+/=?^_`{|}~-]+)*$/i.test(local)) return false;
    if (domain.length < 4 || !domain.includes('.') || domain.trim() !== domain || domain.startsWith('.') || domain.endsWith('.')) return false;
    return domain.split('.').every((subdomain) => /^[a-z0-9-]+$/i.test(subdomain) && !subdomain.startsWith('-') && !subdomain.endsWith('-'));
  };

  const removeTransfer = () => { if (!stateKey) return; try { sessionStorage.removeItem(stateKey); } catch (_) {} };
  const isStaffUrl = (url) => url.origin === window.location.origin && url.pathname === window.location.pathname && url.searchParams.get('page') === 'sc21-school-communication' && (url.searchParams.get('tab') || 'staff') === 'staff';

  if (table && search && form && category && availabilitySelect) {
    document.documentElement.classList.add('sc21-admin-enhanced');
    const rows = [...table.tBodies[0].querySelectorAll('tr[data-sc21-category]')];
    const region = document.querySelector('.sc21-staff-table-region');
    const selectAll = table.querySelector('#sc21-select-all-staff');
    const selectionSummary = document.querySelector('.sc21-selection-summary');
    const selectedCount = selectionSummary?.querySelector('.sc21-selected-count');
    const clearSelection = selectionSummary?.querySelector('.sc21-clear-selection');
    const bulkActivateButton = document.querySelector('#sc21-bulk-activate');
    const bulkDeactivateButton = document.querySelector('#sc21-bulk-deactivate');
    const bulkToggleForms = [...document.querySelectorAll('.sc21-bulk-toggle-form')];
    const bulkExportButton = document.querySelector('#sc21-bulk-export');
    const bulkExportForm = document.querySelector('#sc21-bulk-export-form');
    const bulkDeleteButton = document.querySelector('#sc21-bulk-delete');
    const bulkDeleteForm = document.querySelector('#sc21-bulk-delete-form');
    const bulkDeleteDialog = document.querySelector('#sc21-bulk-delete-dialog');
    const bulkDeleteMessage = document.querySelector('#sc21-bulk-delete-message');
    const bulkDeleteConfirm = document.querySelector('#sc21-bulk-delete-confirm');
    const bulkDeleteCancel = document.querySelector('.sc21-bulk-delete-cancel');
    const importButton = document.querySelector('#sc21-open-import');
    const importDialog = document.querySelector('#sc21-import-dialog');
    const importFile = document.querySelector('#sc21-staff-workbook');
    const importClose = document.querySelector('.sc21-import-close');
    const importCancel = document.querySelector('.sc21-import-cancel');
    const importForm = document.querySelector('#sc21-import-form');
    const importSubmit = importForm?.querySelector('[type="submit"]');
    const importUploadView = importForm?.querySelector('.sc21-import-upload-view');
    const importFeedback = document.querySelector('#sc21-import-feedback');
    const importPreview = document.querySelector('.sc21-import-preview');
    const importPreviewBody = importPreview?.querySelector('tbody');
    const importErrorsFilter = importPreview?.querySelector('.sc21-import-errors-filter input');
    const importChangeFile = importPreview?.querySelector('.sc21-import-change-file');
    const importActions = importForm?.querySelector('.sc21-import-dialog-actions');
    const selectedStaffIds = new Set();
    rows.forEach((row) => {
      const name = row.querySelector('.sc21-staff-name');
      const edit = row.querySelector('.sc21-staff-actions > a');
      if (!name || !edit) return;
      const link = document.createElement('a');
      link.className = 'sc21-staff-name-link'; link.href = edit.href;
      link.setAttribute('aria-label', `Επεξεργασία μέλους προσωπικού ${name.textContent.trim()}`);
      const icon = document.createElement('span'); icon.className = 'dashicons dashicons-edit'; icon.setAttribute('aria-hidden', 'true');
      name.replaceWith(link); link.append(icon, name);
    });
    const categoryOptions = [...category.options].map((option) => option.value);
    const availabilityOptions = [...availabilitySelect.options].map((option) => option.value);
    const initialUrl = new URL(window.location.href);
    const normalize = (value) => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('el').replace(/ς/g, 'σ').trim();
    const validFocus = (focus) => {
      if (!focus || typeof focus !== 'object') return null;
      if (focus.kind === 'add' || focus.kind === 'search') return { kind: focus.kind };
      if (focus.kind === 'sort' && sortKeys.includes(focus.orderby)) return { kind: 'sort', orderby: focus.orderby };
      if (['edit', 'toggle', 'delete'].includes(focus.kind) && typeof focus.staffId === 'string' && uuidPattern.test(focus.staffId)) return { kind: focus.kind, staffId: focus.staffId };
      return null;
    };
    const destinationFromUrl = (url) => ({
      path: url.pathname,
      page: url.searchParams.get('page') || '',
      tab: url.searchParams.get('tab') || 'staff',
      category: categoryOptions.includes(url.searchParams.get('sc21_category')) ? url.searchParams.get('sc21_category') : 'all',
      availability: availabilityOptions.includes(url.searchParams.get('sc21_availability')) ? url.searchParams.get('sc21_availability') : 'all',
      orderby: sortKeys.includes(url.searchParams.get('sc21_orderby')) ? url.searchParams.get('sc21_orderby') : 'name',
      order: url.searchParams.get('sc21_order')?.toUpperCase() === 'DESC' ? 'DESC' : 'ASC',
      action: url.searchParams.get('sc21_action') || '',
      staffId: url.searchParams.get('staff_id') || '',
    });
    const validDestination = (destination) => destination && typeof destination === 'object' && destination.path === window.location.pathname && destination.page === 'sc21-school-communication' && destination.tab === 'staff' && categoryOptions.includes(destination.category) && availabilityOptions.includes(destination.availability) && sortKeys.includes(destination.orderby) && ['ASC', 'DESC'].includes(destination.order) && ['', 'add', 'edit'].includes(destination.action) && (destination.action === 'edit' ? uuidPattern.test(destination.staffId) : destination.staffId === '');
    const sameDestination = (first, second) => ['path', 'page', 'tab', 'category', 'availability', 'orderby', 'order', 'action', 'staffId'].every((key) => first[key] === second[key]);
    const staffDestination = (state) => ({ path: window.location.pathname, page: 'sc21-school-communication', tab: 'staff', category: state.category, availability: state.availability, orderby: state.orderby, order: state.order, action: '', staffId: '' });
    const readTransfer = () => {
      if (!stateKey) return null;
      let raw; let state;
      try { raw = sessionStorage.getItem(stateKey); state = raw ? JSON.parse(raw) : null; } catch (_) { removeTransfer(); return null; }
      if (!state || typeof state !== 'object' || state.version !== 1 || state.scope !== stateScope || !Number.isFinite(state.createdAt) || state.createdAt > Date.now() || Date.now() - state.createdAt > transferAge || typeof state.search !== 'string' || state.search.length > 500 || !categoryOptions.includes(state.category) || !availabilityOptions.includes(state.availability) || !sortKeys.includes(state.orderby) || !['ASC', 'DESC'].includes(state.order) || !Number.isFinite(state.pageY) || state.pageY < 0 || !Number.isFinite(state.tableX) || state.tableX < 0 || !validDestination(state.destination)) { removeTransfer(); return null; }
      const focus = validFocus(state.focus);
      if (state.focus && !focus) { removeTransfer(); return null; }
      return { raw, state: { ...state, search: state.search.trim(), focus } };
    };
    const hasExplicit = (key) => initialUrl.searchParams.has(key);
    let serverOrderby = sortKeys.includes(initialUrl.searchParams.get('sc21_orderby')) ? initialUrl.searchParams.get('sc21_orderby') : 'name';
    let serverOrder = initialUrl.searchParams.get('sc21_order')?.toUpperCase() === 'DESC' ? 'DESC' : 'ASC';
    let transfer = readTransfer();
    if (transfer && (!sameDestination(transfer.state.destination, destinationFromUrl(initialUrl)) || hasExplicit('sc21_search') || (hasExplicit('sc21_category') && transfer.state.category !== category.value) || (hasExplicit('sc21_availability') && transfer.state.availability !== availabilitySelect.value) || (hasExplicit('sc21_orderby') && transfer.state.orderby !== serverOrderby) || (hasExplicit('sc21_order') && transfer.state.order !== serverOrder))) { removeTransfer(); transfer = null; }
    if (transfer && !hasExplicit('sc21_search') && !search.value) search.value = transfer.state.search;
    if (transfer && !hasExplicit('sc21_category')) category.value = transfer.state.category;
    let availability = transfer && !hasExplicit('sc21_availability') ? transfer.state.availability : (availabilitySelect.value || 'all');
    const filters = document.createElement('div');
    filters.className = 'sc21-live-filters';
    filters.innerHTML = '<button type="button" data-filter="all">Όλο το προσωπικό <span></span></button><button type="button" data-filter="available">Διαθέσιμοι <span></span></button><button type="button" data-filter="unavailable">Μη διαθέσιμοι <span></span></button>';
    form.append(filters);
    const submit = form.querySelector('[type="submit"]'); if (submit) submit.hidden = true;
    availabilitySelect.hidden = true;
    let timer;
    let returnFocus = transfer?.state.focus || null;
    const currentState = () => ({ search: search.value.trim(), category: category.value, availability, orderby: serverOrderby, order: serverOrder });
    const writeTransfer = (focus = returnFocus, nextState = {}, destination = null) => {
      if (!stateKey) return;
      const state = { ...currentState(), ...nextState };
      const payload = { version: 1, scope: stateScope, createdAt: Date.now(), ...state, destination: destination || staffDestination(state), pageY: Math.max(0, window.scrollY || 0), tableX: Math.max(0, region?.scrollLeft || 0), focus: validFocus(focus) };
      try { sessionStorage.setItem(stateKey, JSON.stringify(payload)); } catch (_) {}
    };
    const canonicalUrl = (href) => { const url = new URL(href, window.location.origin); url.searchParams.delete('sc21_search'); url.searchParams.set('sc21_category', category.value); url.searchParams.set('sc21_availability', availability); return url; };
    const navigationLinks = [...document.querySelectorAll('.sc21-sort-link, .sc21-staff-name-link, .sc21-staff-actions > a, .sc21-section-heading a.button, .sc21-modal-footer-actions a')];
    const sortLinks = navigationLinks.filter((link) => link.matches('.sc21-sort-link'));
    sortLinks.forEach((link) => { link.dataset.sc21SortKey = new URL(link.href, window.location.origin).searchParams.get('sc21_orderby') || 'name'; });
    const updateNavigationLinks = () => navigationLinks.forEach((link) => {
      const url = canonicalUrl(link.href);
      url.searchParams.set('sc21_orderby', serverOrderby);
      url.searchParams.set('sc21_order', serverOrder.toLowerCase());
      if (link.matches('.sc21-sort-link')) {
        const key = link.dataset.sc21SortKey || 'name';
        url.searchParams.set('sc21_orderby', key);
        url.searchParams.set('sc21_order', (key === serverOrderby && serverOrder === 'ASC' ? 'DESC' : 'ASC').toLowerCase());
      }
      link.href = url.toString();
    });
    const focusFromLink = (link) => {
      const url = new URL(link.href, window.location.origin);
      if (link.matches('.sc21-sort-link')) return { kind: 'sort', orderby: url.searchParams.get('sc21_orderby') || 'name' };
      if (link.matches('.sc21-staff-name-link, .sc21-staff-actions > a')) return { kind: 'edit', staffId: url.searchParams.get('staff_id') || '' };
      if (link.matches('.sc21-section-heading .button')) return { kind: 'add' };
      return returnFocus;
    };
    const focusFromMutation = (mutation) => {
      const staffId = mutation.querySelector('input[name="staff_id"]')?.value || '';
      if (mutation.matches('.sc21-quick-action')) return { kind: 'toggle', staffId };
      if (mutation.matches('.sc21-delete')) return { kind: 'delete', staffId };
      return staffId ? { kind: 'edit', staffId } : { kind: 'add' };
    };
    const selectionInputs = (visibleOnly = false) => rows.map((row) => ({ row, input: row.querySelector('.sc21-staff-selection') })).filter(({ row, input }) => input && (!visibleOnly || !row.hidden));
    const updateSelection = () => {
      selectionInputs().forEach(({ row, input }) => { const selected = selectedStaffIds.has(input.value); input.checked = selected; row.classList.toggle('is-selected', selected); });
      const visible = selectionInputs(true);
      const selectedVisible = visible.filter(({ input }) => selectedStaffIds.has(input.value)).length;
      if (selectAll) {
        selectAll.checked = visible.length > 0 && selectedVisible === visible.length;
        selectAll.indeterminate = selectedVisible > 0 && selectedVisible < visible.length;
        selectAll.disabled = visible.length === 0;
      }
      if (selectionSummary) selectionSummary.hidden = selectedStaffIds.size === 0;
      if (selectedCount) selectedCount.textContent = `Επιλεγμένες εγγραφές: ${selectedStaffIds.size}`;
      const selectedRows = selectionInputs().filter(({ input }) => selectedStaffIds.has(input.value)).map(({ row }) => row);
      if (bulkActivateButton) bulkActivateButton.disabled = !selectedRows.some((row) => row.dataset.sc21Active !== '1' && row.dataset.sc21CanActivate === '1');
      if (bulkDeactivateButton) bulkDeactivateButton.disabled = !selectedRows.some((row) => row.dataset.sc21Active === '1');
      if (bulkExportButton) bulkExportButton.disabled = selectedStaffIds.size === 0;
      if (bulkDeleteButton) bulkDeleteButton.disabled = selectedStaffIds.size === 0;
    };
    const sortRows = () => {
      const sortValue = (row) => {
        if (serverOrderby === 'availability') return row.querySelector('.is-available') ? '0' : '1';
        if (serverOrderby === 'category') return row.querySelector('.sc21-staff-category')?.textContent || '';
        if (serverOrderby === 'details') return row.querySelector('.sc21-staff-details')?.textContent || '';
        if (serverOrderby === 'email') return row.querySelector('.sc21-staff-email')?.textContent || '';
        return row.querySelector('.sc21-staff-name')?.textContent || '';
      };
      const ordered = rows.slice().sort((first, second) => {
        const firstValue = sortValue(first); const secondValue = sortValue(second);
        if (serverOrderby === 'email' && Boolean(firstValue) !== Boolean(secondValue)) return firstValue ? -1 : 1;
        let comparison = normalize(firstValue).localeCompare(normalize(secondValue), 'el', { numeric: true });
        if (comparison && serverOrder === 'DESC') comparison *= -1;
        if (!comparison) comparison = normalize(first.dataset.sc21StaffId || '').localeCompare(normalize(second.dataset.sc21StaffId || ''), 'en');
        return comparison;
      });
      ordered.forEach((row) => table.tBodies[0].append(row));
      sortLinks.forEach((link) => {
        const active = link.dataset.sc21SortKey === serverOrderby;
        const header = link.closest('th');
        if (active) header?.setAttribute('aria-sort', serverOrder === 'ASC' ? 'ascending' : 'descending'); else header?.removeAttribute('aria-sort');
        const indicator = link.querySelector('.sc21-sort-indicator'); if (indicator) indicator.textContent = active ? (serverOrder === 'ASC' ? '↑' : '↓') : '↕';
        const description = link.querySelector('.screen-reader-text'); if (description) description.textContent = active ? (serverOrder === 'ASC' ? 'Αύξουσα ταξινόμηση' : 'Φθίνουσα ταξινόμηση') : 'Επιλέξτε για ταξινόμηση';
      });
    };
    let appliedFilterSignature = null;
    const apply = () => {
      clearTimeout(timer);
      const filterSignature = `${normalize(search.value)}\u0000${category.value}\u0000${availability}`;
      if (appliedFilterSignature !== null && appliedFilterSignature !== filterSignature) selectedStaffIds.clear();
      appliedFilterSignature = filterSignature;
      const term = normalize(search.value); let visibleCount = 0;
      rows.forEach((row) => {
        const matches = !term || normalize(row.dataset.sc21Search || '').includes(term);
        const visible = matches && (category.value === 'all' || row.dataset.sc21Category === category.value) && (availability === 'all' || (availability === 'available') === (row.querySelector('.is-available') !== null));
        row.hidden = !visible; if (visible) visibleCount += 1;
      });
      filters.querySelectorAll('button').forEach((button) => { const selected = button.dataset.filter === availability; button.classList.toggle('is-active', selected); button.setAttribute('aria-pressed', String(selected)); button.querySelector('span').textContent = `(${button.dataset.filter === 'all' ? rows.length : rows.filter((row) => (row.querySelector('.is-available') !== null) === (button.dataset.filter === 'available')).length})`; });
      if (count) count.textContent = `Εμφανίζονται ${visibleCount} από ${rows.length} εγγραφές`;
      const empty = table.tBodies[0].querySelector('.sc21-empty-state');
      if (empty) empty.hidden = visibleCount !== 0;
      if (clear) clear.hidden = !(search.value.trim() || category.value !== 'all' || availability !== 'all');
      updateNavigationLinks();
      updateSelection();
    };
    const isVisible = (element) => Boolean(element && !element.hidden && !element.closest('[hidden]') && element.getClientRects().length);
    const controlForFocus = (focus) => {
      if (!focus) return null;
      if (focus.kind === 'add') return document.querySelector('.sc21-section-heading .button');
      if (focus.kind === 'sort') return navigationLinks.find((link) => link.matches('.sc21-sort-link') && new URL(link.href, window.location.origin).searchParams.get('sc21_orderby') === focus.orderby) || null;
      if (focus.kind === 'edit') return navigationLinks.find((link) => link.matches('.sc21-staff-actions > a') && new URL(link.href, window.location.origin).searchParams.get('staff_id') === focus.staffId) || null;
      if (focus.kind === 'toggle') return [...document.querySelectorAll('.sc21-quick-action')].find((action) => action.querySelector('input[name="staff_id"]')?.value === focus.staffId)?.querySelector('button') || null;
      return null;
    };
    const restoreTransfer = () => {
      if (!transfer) return;
      window.requestAnimationFrame(() => {
        if (region) region.scrollLeft = Math.min(transfer.state.tableX, Math.max(0, region.scrollWidth - region.clientWidth));
        window.scrollTo(0, Math.min(transfer.state.pageY, Math.max(0, document.documentElement.scrollHeight - window.innerHeight)));
        window.requestAnimationFrame(() => {
          if (!editor) {
            const target = controlForFocus(returnFocus);
            const focusTarget = isVisible(target) ? target : (isVisible(search) ? search : null);
            if (focusTarget) { try { focusTarget.focus({ preventScroll: true }); } catch (_) { focusTarget.focus(); } }
          }
          try { if (sessionStorage.getItem(stateKey) === transfer.raw) sessionStorage.removeItem(stateKey); } catch (_) {}
        });
      });
    };
    workflow = {
      writeTransfer,
      returnToStaff: () => { const url = canonicalUrl(window.location.href); url.searchParams.delete('sc21_action'); url.searchParams.delete('staff_id'); return url; },
      returnFocus: () => returnFocus,
    };
    search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(apply, 250); });
    category.addEventListener('change', apply);
    filters.addEventListener('click', (event) => { const button = event.target.closest('button[data-filter]'); if (!button) return; availability = button.dataset.filter; availabilitySelect.value = availability; apply(); });
    clear?.addEventListener('click', (event) => { event.preventDefault(); search.value = ''; category.value = 'all'; availability = 'all'; availabilitySelect.value = 'all'; removeTransfer(); apply(); });
    form.addEventListener('submit', (event) => { event.preventDefault(); apply(); });
    selectionInputs().forEach(({ input }) => input.addEventListener('change', () => { if (input.checked) selectedStaffIds.add(input.value); else selectedStaffIds.delete(input.value); updateSelection(); }));
    selectAll?.addEventListener('change', () => { selectionInputs(true).forEach(({ input }) => { if (selectAll.checked) selectedStaffIds.add(input.value); else selectedStaffIds.delete(input.value); }); updateSelection(); });
    clearSelection?.addEventListener('click', () => { selectedStaffIds.clear(); updateSelection(); });
    const deleteLabels = (count) => count === 1 ? {
      message: 'Πρόκειται να διαγράψετε 1 επιλεγμένη εγγραφή προσωπικού. Η ενέργεια αυτή δεν μπορεί να αναιρεθεί.',
      confirm: 'Διαγραφή 1 εγγραφής',
    } : {
      message: `Πρόκειται να διαγράψετε ${count} επιλεγμένες εγγραφές προσωπικού. Η ενέργεια αυτή δεν μπορεί να αναιρεθεί.`,
      confirm: `Διαγραφή ${count} εγγραφών`,
    };
    const syncBulkFields = (bulkForm) => {
      if (!bulkForm) return;
      bulkForm.querySelectorAll('input[name="staff_ids[]"]').forEach((input) => input.remove());
      selectedStaffIds.forEach((id) => { const input = document.createElement('input'); input.type = 'hidden'; input.name = 'staff_ids[]'; input.value = id; bulkForm.append(input); });
    };
    bulkDeleteButton?.addEventListener('click', () => {
      apply();
      if (!selectedStaffIds.size || !bulkDeleteDialog?.showModal) return;
      const labels = deleteLabels(selectedStaffIds.size);
      if (bulkDeleteMessage) bulkDeleteMessage.textContent = labels.message;
      if (bulkDeleteConfirm) bulkDeleteConfirm.textContent = labels.confirm;
      bulkDeleteDialog.showModal();
    });
    bulkDeleteCancel?.addEventListener('click', () => bulkDeleteDialog?.close());
    bulkDeleteDialog?.addEventListener('cancel', (event) => { event.preventDefault(); bulkDeleteDialog.close(); });
    bulkDeleteDialog?.addEventListener('close', () => bulkDeleteButton?.focus({ preventScroll: true }));
    if (importButton && importDialog?.showModal && importForm && importFile && importSubmit) {
      const importConfig = window.sc21ExcelPreview || {};
      let importRequest = null;
      let importSequence = 0;
		let importPlans = null;
		let importExecuting = false;
      let importCompleted = false;
      const importPreviewRegion = importPreview?.querySelector('.sc21-import-preview-region');
      const importPreviewTable = importPreview?.querySelector('.sc21-import-preview-table');
      const importFilename = importPreview?.querySelector('.sc21-import-filename span');
      const importEmptyMessage = importPreview?.querySelector('.sc21-import-empty-message');
      const importErrorGuidance = importPreview?.querySelector('.sc21-import-error-guidance');
      const importSuccessMessage = importPreview?.querySelector('.sc21-import-success-message');
      const importRegistryNote = importPreview?.querySelector('.sc21-import-registry-note');
      const importPreviewTitle = importPreview?.querySelector('#sc21-import-preview-title');
      const importCancelButtons = [...importDialog.querySelectorAll('.sc21-import-cancel')];
      const importErrorsSection = document.createElement('section');
      importErrorsSection.className = 'sc21-import-errors-section'; importErrorsSection.hidden = true;
      const importErrorsTitle = document.createElement('h4'); importErrorsTitle.textContent = 'Σφάλματα ελέγχου ανά γραμμή';
      const importErrorsList = document.createElement('div'); importErrorsList.className = 'sc21-import-errors-list';
      importErrorsSection.append(importErrorsTitle, importErrorsList);
      importPreviewRegion?.before(importErrorsSection);
      const importModeSection = document.createElement('section');
      importModeSection.className = 'sc21-import-mode-section'; importModeSection.hidden = true;
      const importModeTitle = document.createElement('h4'); importModeTitle.textContent = 'Τρόπος εισαγωγής';
      const importModeChoices = document.createElement('div'); importModeChoices.className = 'sc21-import-mode-choices';
      const importPlanSummary = document.createElement('div'); importPlanSummary.className = 'sc21-import-plan-summary';
      const importReplaceConfirm = document.createElement('label'); importReplaceConfirm.className = 'sc21-import-replace-confirm'; importReplaceConfirm.hidden = true;
      const importReplaceInput = document.createElement('input'); importReplaceInput.type = 'checkbox'; importReplaceInput.value = '1';
      const importReplaceText = document.createElement('span');
      importReplaceConfirm.append(importReplaceInput, importReplaceText);
      importModeSection.append(importModeTitle, importModeChoices, importPlanSummary, importReplaceConfirm);
      importErrorsSection.after(importModeSection);
      const importResult = document.createElement('section');
      importResult.className = 'sc21-import-result'; importResult.hidden = true; importResult.setAttribute('aria-live', 'polite');
      const importResultTitle = document.createElement('h3'); importResultTitle.tabIndex = -1;
      const importResultMessage = document.createElement('p');
      const importResultCounts = document.createElement('dl'); importResultCounts.className = 'sc21-import-result-counts';
      importResult.append(importResultTitle, importResultMessage, importResultCounts);
      importPreview?.after(importResult);
      const importExecute = document.createElement('button');
      importExecute.type = 'button'; importExecute.className = 'button button-primary sc21-import-execute'; importExecute.hidden = true; importExecute.textContent = 'Εκτέλεση εισαγωγής';
      importActions?.prepend(importExecute);
      if (importChangeFile && importActions) importActions.prepend(importChangeFile);
      if (importPreviewTable) {
        importPreviewTable.querySelector('thead th:last-child')?.remove();
        const colgroup = document.createElement('colgroup');
        ['72px', '110px', '170px', '160px', '160px', '110px', '220px', '220px', '130px'].forEach((width) => { const col = document.createElement('col'); col.style.width = width; colgroup.append(col); });
        importPreviewTable.prepend(colgroup);
      }
      const setImportSubmit = (disabled, label = 'Έλεγχος αρχείου') => { importSubmit.disabled = disabled; importSubmit.setAttribute('aria-disabled', String(disabled)); importSubmit.textContent = label; };
      const setImportFeedback = (message = '', error = false) => { if (!importFeedback) return; importFeedback.textContent = message; importFeedback.classList.toggle('is-error', error); };
      const resetImportPreview = (clearFile = false) => {
        importSequence += 1;
        importRequest?.abort(); importRequest = null;
        importCompleted = false;
        importUploadView.hidden = false; importPreview.hidden = true;
        importDialog.classList.remove('is-preview');
        if (importPreviewBody) importPreviewBody.replaceChildren();
        importErrorsList.replaceChildren(); importErrorsSection.hidden = true;
        importModeChoices.replaceChildren(); importModeSection.hidden = true; importPlanSummary.replaceChildren(); importReplaceConfirm.hidden = true; importReplaceInput.checked = false; importExecute.hidden = true; importExecute.disabled = false; importPlans = null;
        importResult.hidden = true; importResultTitle.textContent = ''; importResultMessage.textContent = ''; importResultCounts.replaceChildren();
        if (importErrorsFilter) { importErrorsFilter.checked = false; importErrorsFilter.closest('label').hidden = true; }
        importPreviewRegion?.removeAttribute('hidden');
        importEmptyMessage.hidden = true; importErrorGuidance.hidden = true; importSuccessMessage.hidden = true; if (importRegistryNote) importRegistryNote.hidden = true;
        importChangeFile.hidden = true; importChangeFile.disabled = false; importSubmit.hidden = false;
        importChangeFile.textContent = 'Επιλογή άλλου αρχείου';
        importCancelButtons.forEach((button) => { button.textContent = 'Ακύρωση'; button.classList.remove('button-primary'); });
        setImportFeedback();
        if (clearFile) importFile.value = '';
        setImportSubmit(!importFile.files?.length);
      };
      const renderImportPreview = (payload, filename) => {
        const summary = payload && typeof payload === 'object' ? payload : {};
        const records = Array.isArray(summary.records) ? summary.records : [];
        if (importPreviewBody) {
          importPreviewBody.replaceChildren();
          records.forEach((record) => {
            const row = document.createElement('tr'); const errors = Array.isArray(record.errors) ? record.errors : [];
            row.dataset.sc21ImportInvalid = String(!record.valid);
            row.classList.toggle('is-invalid', !record.valid);
            const values = [record.source_row || '', record.valid ? 'Έγκυρη' : 'Με σφάλματα', record.full_name, record.category, record.specialty, record.classroom, record.official_email, record.alternative_email, record.availability];
            values.forEach((value) => { const cell = document.createElement('td'); cell.textContent = String(value || '—'); row.append(cell); });
            importPreviewBody.append(row);
          });
        }
        importErrorsList.replaceChildren();
        records.filter((record) => Array.isArray(record.errors) && record.errors.length).forEach((record) => {
          const group = document.createElement('article'); group.className = 'sc21-import-error-group';
          const heading = document.createElement('h5'); heading.textContent = `Γραμμή ${record.source_row}`;
          const list = document.createElement('ul'); record.errors.forEach((error) => { const item = document.createElement('li'); item.textContent = `${String(error.field || '')}: ${String(error.message || '')}`; list.append(item); });
          group.append(heading, list); importErrorsList.append(group);
        });
        if (importFilename) importFilename.textContent = filename;
        importPreview?.querySelector('[data-sc21-import-total]')?.replaceChildren(`Συμπληρωμένες εγγραφές: ${Number(summary.total) || 0}`);
        importPreview?.querySelector('[data-sc21-import-valid]')?.replaceChildren(`Έγκυρες: ${Number(summary.valid) || 0}`);
        importPreview?.querySelector('[data-sc21-import-invalid]')?.replaceChildren(`Με σφάλματα: ${Number(summary.invalid) || 0} · Συνολικά σφάλματα: ${Number(summary.errors) || 0}`);
        const empty = !Number(summary.total); const invalid = Number(summary.invalid) || 0;
        importEmptyMessage.hidden = !empty; importErrorGuidance.hidden = empty || !invalid; importSuccessMessage.hidden = true;
        if (importRegistryNote) {
          importRegistryNote.hidden = empty || Boolean(invalid);
          importRegistryNote.textContent = 'Το αρχείο ελέγχθηκε επιτυχώς. Δεν έχουν γίνει ακόμη αλλαγές στο μητρώο.';
        }
        importPreviewRegion?.toggleAttribute('hidden', empty);
        importErrorsSection.hidden = empty || !invalid;
        if (importErrorsFilter) importErrorsFilter.closest('label').hidden = !invalid;
        importUploadView.hidden = true; importPreview.hidden = false; importDialog.classList.toggle('is-preview', !empty);
        importCancelButtons.forEach((button) => { button.textContent = 'Κλείσιμο'; });
        importChangeFile.hidden = false; importSubmit.hidden = true;
        const plans = summary.plans && typeof summary.plans === 'object' ? summary.plans : null; importPlans = plans;
        let selectedMode = 'append';
        const renderPlan = () => {
          const selected = importModeChoices.querySelector('input[name="sc21-import-mode"]:checked')?.value || 'append';
          const plan = plans?.[selected]?.counts;
          if (!plan) return;
          importPlanSummary.replaceChildren();
          const registry = document.createElement('p'); registry.className = 'sc21-import-plan-registry'; registry.textContent = `Μητρώο: ${plan.current} → ${plan.result}`;
          const details = document.createElement('dl'); details.className = 'sc21-import-plan-details';
          [['Νέες', plan.new], ['Ενημερώσεις', plan.updated], ['Αμετάβλητες', plan.unchanged], ['Παραλείψεις', plan.skipped], ['Διαγραφές', plan.deleted]].forEach(([label, value]) => {
            const item = document.createElement('div'); if ('Διαγραφές' === label && Number(value)) item.className = 'is-destructive';
            const term = document.createElement('dt'); term.textContent = String(label);
            const definition = document.createElement('dd'); definition.textContent = String(Number(value) || 0);
            item.append(term, definition); details.append(item);
          });
          importPlanSummary.classList.toggle('has-deletions', Number(plan.deleted) > 0);
          importPlanSummary.append(registry, details);
          const replace = selected === 'replace';
          importReplaceConfirm.hidden = !replace;
          if (!replace) importReplaceInput.checked = false;
          if (replace) {
            const deleted = Number(plan.deleted) || 0;
            const confirmation = deleted
              ? (1 === deleted ? 'Κατανοώ ότι θα διαγραφεί 1 εγγραφή και ότι η ενέργεια δεν αναιρείται.' : `Κατανοώ ότι θα διαγραφούν ${deleted} εγγραφές και ότι η ενέργεια δεν αναιρείται.`)
              : 'Κατανοώ ότι η αντικατάσταση μητρώου δεν αναιρείται.';
            importReplaceText.textContent = ` ${confirmation} Το μητρώο θα περιέχει μόνο τις εγγραφές του Excel. Ελέγχω ότι το αρχείο περιλαμβάνει όλο το προσωπικό που θέλω να διατηρήσω.`;
          }
          importExecute.classList.toggle('button-danger', replace); importExecute.textContent = replace ? 'Αντικατάσταση μητρώου' : 'Εκτέλεση εισαγωγής'; importExecute.disabled = replace && !importReplaceInput.checked;
        };
        if (!empty && !invalid && plans) {
          const choices = [
            ['append', 'Προσθήκη νέων εγγραφών', 'Προσθέτει μόνο νέες εγγραφές. Το υπάρχον προσωπικό δεν αλλάζει.'],
            ['merge', 'Προσθήκη και ενημέρωση', 'Προσθέτει νέες εγγραφές και ενημερώνει τις υπάρχουσες που αναγνωρίζονται από το αρχείο.'],
            ['replace', 'Αντικατάσταση μητρώου', 'Διατηρεί μόνο το προσωπικό που περιλαμβάνεται στο αρχείο.'],
          ];
          choices.forEach(([value, label, description], index) => { const labelNode = document.createElement('label'); const input = document.createElement('input'); input.type = 'radio'; input.name = 'sc21-import-mode'; input.value = value; input.checked = index === 0; const strong = document.createElement('strong'); strong.textContent = label; const detail = document.createElement('span'); detail.textContent = description; labelNode.append(input, strong, detail); importModeChoices.append(labelNode); });
          importModeChoices.onchange = () => {
            const nextMode = importModeChoices.querySelector('input[name="sc21-import-mode"]:checked')?.value || 'append';
            if (nextMode !== selectedMode) importReplaceInput.checked = false;
            selectedMode = nextMode; renderPlan();
          };
          importReplaceInput.onchange = renderPlan;
          importModeSection.hidden = false; importExecute.hidden = false; renderPlan();
        }
        setImportFeedback();
        window.requestAnimationFrame(() => {
          const target = invalid ? importErrorsSection : importPreviewTitle;
          if (target && !target.hidden) { target.tabIndex = -1; target.focus({ preventScroll: true }); }
        });
      };
      importButton.addEventListener('click', () => { resetImportPreview(true); importDialog.showModal(); importFile.focus(); });
      importFile.addEventListener('change', () => { resetImportPreview(false); });
      importErrorsFilter?.addEventListener('change', () => { importPreviewBody?.querySelectorAll('tr').forEach((row) => { row.hidden = importErrorsFilter.checked && row.dataset.sc21ImportInvalid !== 'true'; }); });
      importChangeFile?.addEventListener('click', () => { resetImportPreview(true); importFile.click(); });
      importForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const file = importFile.files?.[0];
        if (!file || importRequest || !importConfig.url || !importConfig.nonce) return;
        const sequence = ++importSequence; importRequest = new AbortController();
        setImportSubmit(true, 'Γίνεται έλεγχος…'); setImportFeedback('Γίνεται ασφαλής έλεγχος του αρχείου. Δεν αλλάζει το μητρώο προσωπικού.');
        const data = new FormData(importForm); data.set('action', 'sc21_validate_staff_upload'); data.set('_ajax_nonce', importConfig.nonce);
        try {
          const response = await fetch(importConfig.url, { method: 'POST', body: data, credentials: 'same-origin', signal: importRequest.signal });
          const result = await response.json();
          if (sequence !== importSequence || !importDialog.open) return;
          if (!response.ok || !result.success) throw new Error(result?.data?.message || 'Ο έλεγχος του αρχείου δεν ολοκληρώθηκε.');
          renderImportPreview(result.data, file.name);
        } catch (error) {
          if (sequence !== importSequence || error.name === 'AbortError') return;
          setImportFeedback(error instanceof Error ? error.message : 'Ο έλεγχος του αρχείου δεν ολοκληρώθηκε.', true);
          setImportSubmit(false);
        } finally {
          if (sequence === importSequence) importRequest = null;
        }
      });
      importExecute.addEventListener('click', async () => {
        const file = importFile.files?.[0];
        const mode = importModeChoices.querySelector('input[name="sc21-import-mode"]:checked')?.value || '';
        const token = importModeChoices.querySelector(`input[name="sc21-import-mode"][value="${mode}"]`) && importPlans?.[mode]?.token;
        if (!file || !mode || !token || importRequest || (mode === 'replace' && !importReplaceInput.checked)) return;
        importExecuting = true; importRequest = new AbortController(); importExecute.disabled = true; importChangeFile.disabled = true;
        setImportFeedback('Γίνεται εισαγωγή και επανέλεγχος του αρχείου. Μην κλείσετε το παράθυρο.');
        const data = new FormData(); data.set('action', 'sc21_execute_staff_import'); data.set('_ajax_nonce', importConfig.executeNonce || ''); data.set('sc21_import_mode', mode); data.set('sc21_import_token', token); data.set('sc21_replace_confirm', importReplaceInput.checked ? '1' : '0'); data.set('sc21_staff_workbook', file, file.name);
        try {
          const response = await fetch(importConfig.url, { method: 'POST', body: data, credentials: 'same-origin', signal: importRequest.signal });
          const result = await response.json();
          if (!response.ok || !result.success) {
            const failure = new Error(result?.data?.message || 'Η εισαγωγή δεν ολοκληρώθηκε. Κάντε νέα προεπισκόπηση.');
            failure.code = result?.data?.code || '';
            throw failure;
          }
          const counts = result.data?.counts || {};
          const changed = Boolean(Number(counts.new) || Number(counts.updated) || Number(counts.deleted));
          importPlans = null; importModeSection.hidden = true; importExecute.hidden = true; importReplaceConfirm.hidden = true; importPreview.hidden = true; importUploadView.hidden = true;
          importChangeFile.hidden = true; importChangeFile.disabled = true; importSubmit.hidden = true; importResult.hidden = false; importDialog.classList.remove('is-preview');
          importCompleted = true; importCancelButtons.forEach((button) => { button.textContent = 'Επιστροφή στο μητρώο'; button.classList.add('button-primary'); });
          importResultTitle.textContent = changed ? 'Η εισαγωγή ολοκληρώθηκε' : 'Ο έλεγχος ολοκληρώθηκε χωρίς αλλαγές';
          importResultMessage.textContent = changed
            ? `Η αλλαγή αποθηκεύτηκε. Τελικό μητρώο: ${Number(counts.result) || 0} εγγραφές.`
            : `Δεν χρειάστηκε αλλαγή. Το μητρώο παραμένει με ${Number(counts.result) || 0} εγγραφές. Επιλέξτε «Επιστροφή στο μητρώο» για να συνεχίσετε.`;
          importResultCounts.replaceChildren();
          if (changed) {
            [['Νέες', counts.new], ['Ενημερώσεις', counts.updated], ['Διαγραφές', counts.deleted], ['Τελικό μητρώο', counts.result]].forEach(([label, value]) => {
              const item = document.createElement('div'); if ('Διαγραφές' === label && Number(value)) item.className = 'is-destructive';
              const term = document.createElement('dt'); term.textContent = String(label);
              const definition = document.createElement('dd'); definition.textContent = String(Number(value) || 0);
              item.append(term, definition); importResultCounts.append(item);
            });
          }
          importExecuting = false;
          setImportFeedback();
          window.requestAnimationFrame(() => importResultTitle.focus({ preventScroll: true }));
        } catch (error) {
          const message = error instanceof Error ? error.message : 'Η εισαγωγή δεν ολοκληρώθηκε. Κάντε νέα προεπισκόπηση.';
          const stale = error && 'stale_preview' === error.code;
          if (stale) {
            importPlans = null; importModeSection.hidden = true; importPlanSummary.replaceChildren(); importReplaceConfirm.hidden = true; importReplaceInput.checked = false; importExecute.hidden = true;
            importRegistryNote && (importRegistryNote.hidden = true); importSuccessMessage.hidden = true;
            importChangeFile.hidden = false; importChangeFile.disabled = false; importSubmit.hidden = false; setImportSubmit(false, 'Νέος έλεγχος αρχείου');
          } else {
            importExecute.disabled = false; importChangeFile.disabled = false;
          }
          setImportFeedback(message, true); importFeedback?.setAttribute('tabindex', '-1');
          window.requestAnimationFrame(() => importFeedback?.focus({ preventScroll: true }));
          importExecuting = false;
        } finally { importRequest = null; }
      });
      const requestImportClose = () => { if (importExecuting || importRequest) { setImportFeedback(importExecuting ? 'Η εισαγωγή βρίσκεται σε εξέλιξη. Περιμένετε το αποτέλεσμα πριν κλείσετε το παράθυρο.' : 'Ο έλεγχος του αρχείου βρίσκεται σε εξέλιξη. Περιμένετε το αποτέλεσμα πριν κλείσετε το παράθυρο.', true); return; } if (importCompleted) { window.location.reload(); return; } resetImportPreview(true); importDialog.close(); };
      importClose?.addEventListener('click', requestImportClose);
      importCancelButtons.forEach((button) => button.addEventListener('click', requestImportClose));
      importDialog.addEventListener('cancel', (event) => { event.preventDefault(); requestImportClose(); });
      importDialog.addEventListener('close', () => { if (!importExecuting) { resetImportPreview(true); importButton.focus({ preventScroll: true }); } });
    }
    bulkToggleForms.forEach((bulkForm) => bulkForm.addEventListener('submit', (event) => { apply(); if (!selectedStaffIds.size) { event.preventDefault(); return; } syncBulkFields(bulkForm); }));
    bulkExportForm?.addEventListener('submit', (event) => { apply(); if (!selectedStaffIds.size) { event.preventDefault(); return; } syncBulkFields(bulkExportForm); });
    bulkDeleteForm?.addEventListener('submit', (event) => { apply(); if (!selectedStaffIds.size) { event.preventDefault(); return; } syncBulkFields(bulkDeleteForm); });
    const editorForm = editor?.querySelector('form');
    if (editorForm) {
      const summary = editorForm.querySelector('#sc21-editor-validation-summary');
      const fields = {
        full_name: { control: editorForm.querySelector('#sc21-full-name'), message: 'Συμπληρώστε το ονοματεπώνυμο.' },
        category: { control: editorForm.querySelector('#sc21-category'), message: 'Επιλέξτε έγκυρη κατηγορία.' },
        specialty: { control: editorForm.querySelector('#sc21-specialty'), message: 'Συμπληρώστε την ειδικότητα.' },
        official_email: { control: editorForm.querySelector('#sc21-official-email'), message: 'Εισαγάγετε μια έγκυρη διεύθυνση email.' },
        alternative_email: { control: editorForm.querySelector('#sc21-alternative-email'), message: 'Εισαγάγετε μια έγκυρη διεύθυνση email.' },
      };
      let records = []; let warningsActive = false;
      try { const parsed = JSON.parse(editorForm.dataset.sc21StaffRecords || '[]'); records = Array.isArray(parsed) ? parsed.filter((record) => record && typeof record === 'object') : []; } catch (_) {}
      const collapse = (value) => String(value || '').trim().replace(/\s+/g, ' ');
      const normalizeName = (value) => normalize(collapse(value));
      const normalizeEmail = (value) => String(value || '').trim().toLocaleLowerCase('en-US');
      const currentId = editorForm.querySelector('[name="staff_id"]')?.value || '';
      const syncDescriptions = (field) => {
        const ids = [field.matches('#sc21-official-email, #sc21-alternative-email') ? 'sc21-contact-email-help' : '', `${field.id}-error`, `${field.id}-warning`].filter((id) => id && editorForm.querySelector(`#${id}`));
        if (ids.length) field.setAttribute('aria-describedby', ids.join(' ')); else field.removeAttribute('aria-describedby');
      };
      const clearField = (key) => {
        const field = fields[key]?.control; if (!field) return;
        field.removeAttribute('aria-invalid');
        editorForm.querySelector(`#${field.id}-error`)?.remove();
        syncDescriptions(field);
      };
      const showField = (key, message) => {
        const field = fields[key]?.control; if (!field) return;
        const id = `${field.id}-error`; let error = editorForm.querySelector(`#${id}`);
        if (!error) { error = document.createElement('span'); error.id = id; error.className = 'sc21-field-error'; field.insertAdjacentElement('afterend', error); }
        error.textContent = message; field.setAttribute('aria-invalid', 'true'); syncDescriptions(field);
      };
      const clearWarnings = () => Object.keys(fields).forEach((key) => {
        const field = fields[key].control; editorForm.querySelector(`#${field.id}-warning`)?.remove(); syncDescriptions(field);
      });
      const showWarning = (key, message) => {
        const field = fields[key]?.control; if (!field) return;
        const id = `${field.id}-warning`; let warning = editorForm.querySelector(`#${id}`);
        if (!warning) { warning = document.createElement('span'); warning.id = id; warning.className = 'sc21-field-warning'; field.insertAdjacentElement('afterend', warning); }
        warning.textContent = message; syncDescriptions(field);
      };
      const recordValue = (record, key) => String(record[key] || '');
      const currentRecord = () => ({
        full_name: fields.full_name.control.value,
        category: fields.category.control.value,
        specialty: fields.specialty.control.value,
        classroom: editorForm.querySelector('#sc21-classroom')?.value || '',
        official_email: fields.official_email.control.value,
        alternative_email: fields.alternative_email.control.value,
        active: Boolean(editorForm.querySelector('[name="active"]')?.checked),
      });
      const sameRecord = (current, record) => normalizeName(current.full_name) === normalizeName(recordValue(record, 'full_name'))
        && current.category === recordValue(record, 'category')
        && collapse(current.specialty) === collapse(recordValue(record, 'specialty'))
        && collapse(current.classroom) === collapse(recordValue(record, 'classroom'))
        && normalizeEmail(current.official_email) === normalizeEmail(recordValue(record, 'official_email'))
        && normalizeEmail(current.alternative_email) === normalizeEmail(recordValue(record, 'alternative_email'))
        && current.active === Boolean(record.active);
      const updateWarnings = () => {
        clearWarnings();
        const current = currentRecord(); const otherRecords = records.filter((record) => recordValue(record, 'id') !== currentId);
        const official = normalizeEmail(current.official_email); const alternative = normalizeEmail(current.alternative_email);
        const identical = otherRecords.some((record) => sameRecord(current, record));
        if (normalizeName(current.full_name) && identical) {
          showWarning('full_name', 'Υπάρχει ήδη καταχώριση με τα ίδια στοιχεία. Ελέγξτε μήπως πρόκειται για διπλή καταχώριση.');
        } else if (normalizeName(current.full_name) && otherRecords.some((record) => normalizeName(recordValue(record, 'full_name')) === normalizeName(current.full_name))) {
          showWarning('full_name', 'Υπάρχει ήδη μέλος προσωπικού με το ίδιο ονοματεπώνυμο.');
        }
        if (official && alternative && official === alternative) {
          showWarning('official_email', 'Έχετε δηλώσει την ίδια διεύθυνση και στα δύο πεδία. Το μήνυμα θα αποσταλεί μία φορά.');
        } else {
          if (official && otherRecords.some((record) => [normalizeEmail(recordValue(record, 'official_email')), normalizeEmail(recordValue(record, 'alternative_email'))].includes(official))) showWarning('official_email', 'Η διεύθυνση χρησιμοποιείται ήδη από άλλο μέλος προσωπικού.');
          if (alternative && otherRecords.some((record) => [normalizeEmail(recordValue(record, 'official_email')), normalizeEmail(recordValue(record, 'alternative_email'))].includes(alternative))) showWarning('alternative_email', 'Η διεύθυνση χρησιμοποιείται ήδη από άλλο μέλος προσωπικού.');
        }
      };
      const validateEditor = (moveFocus) => {
        const errors = new Map();
        const name = fields.full_name.control; const specialty = fields.specialty.control; const categoryControl = fields.category.control;
        const official = fields.official_email.control; const alternative = fields.alternative_email.control;
        if (!name.value.trim()) errors.set('full_name', fields.full_name.message);
        if (!specialty.value.trim()) errors.set('specialty', fields.specialty.message);
        if (![...categoryControl.options].some((option) => option.value === categoryControl.value)) errors.set('category', fields.category.message);
        if (official.value.trim() && !isWordPressEmail(official.value)) errors.set('official_email', fields.official_email.message);
        if (alternative.value.trim() && !isWordPressEmail(alternative.value)) errors.set('alternative_email', fields.alternative_email.message);
        if (editorForm.querySelector('[name="active"]')?.checked && !official.value.trim() && !alternative.value.trim()) errors.set('official_email', 'Ένα διαθέσιμο μέλος προσωπικού χρειάζεται τουλάχιστον μία έγκυρη διεύθυνση email.');
        Object.keys(fields).forEach(clearField); errors.forEach((message, key) => showField(key, message));
        if (summary) summary.hidden = errors.size === 0;
        editorForm.dataset.sc21Validated = errors.size ? 'true' : '';
        if (warningsActive || moveFocus) updateWarnings();
        if (errors.size && moveFocus) {
          const first = fields[errors.keys().next().value]?.control;
          if (first) { first.scrollIntoView({ block: 'nearest' }); first.focus({ preventScroll: true }); }
        }
        return errors.size === 0;
      };
      editorForm.addEventListener('submit', (event) => { warningsActive = true; if (!validateEditor(true)) event.preventDefault(); });
      editorForm.addEventListener('input', () => { if (editorForm.dataset.sc21Validated === 'true' || (summary && !summary.hidden)) validateEditor(false); else if (warningsActive) updateWarnings(); });
      editorForm.addEventListener('change', () => { if (editorForm.dataset.sc21Validated === 'true' || (summary && !summary.hidden)) validateEditor(false); else if (warningsActive) updateWarnings(); });
      editorForm.addEventListener('focusout', (event) => { if (Object.values(fields).some(({ control }) => control === event.target)) { warningsActive = true; updateWarnings(); } });
      const editable = [fields.full_name.control, fields.category.control, fields.specialty.control, editorForm.querySelector('#sc21-classroom'), fields.official_email.control, fields.alternative_email.control, editorForm.querySelector('[name="active"]')].filter(Boolean);
      const snapshot = () => editable.map((control) => control.type === 'checkbox' ? control.checked : control.value);
      const initialSnapshot = snapshot();
      let submissionAccepted = false;
      let beforeUnloadAttached = false;
      const dirty = () => snapshot().some((value, index) => value !== initialSnapshot[index]);
      const beforeUnload = (event) => { event.preventDefault(); event.returnValue = ''; };
      const syncProtection = () => {
        const shouldProtect = !submissionAccepted && dirty();
        if (shouldProtect && !beforeUnloadAttached) { window.addEventListener('beforeunload', beforeUnload); beforeUnloadAttached = true; }
        if (!shouldProtect && beforeUnloadAttached) { window.removeEventListener('beforeunload', beforeUnload); beforeUnloadAttached = false; }
        return shouldProtect;
      };
      editable.forEach((control) => { control.addEventListener('input', syncProtection); control.addEventListener('change', syncProtection); });
      editorForm.addEventListener('submit', (event) => {
        if (event.defaultPrevented) { syncProtection(); return; }
        submissionAccepted = true;
        syncProtection();
      });
      editorProtection = {
        isDirty: () => syncProtection(),
        allowNavigation: () => { submissionAccepted = true; syncProtection(); },
      };
    }
    document.querySelectorAll('.sc21-quick-action, .sc21-delete, .sc21-staff-editor form').forEach((mutation) => mutation.addEventListener('submit', (event) => { if (event.defaultPrevented) return; returnFocus = validFocus(focusFromMutation(mutation)); writeTransfer(returnFocus); mutation.querySelectorAll('input[name="sc21_enhanced"]').forEach((input) => { input.value = '1'; }); mutation.querySelectorAll('input[name="sc21_search"]').forEach((input) => { input.remove(); }); ['sc21_category', 'sc21_availability'].forEach((name) => { const input = mutation.querySelector(`[name="${name}"]`) || document.createElement('input'); input.type = 'hidden'; input.name = name; input.value = name === 'sc21_category' ? category.value : availability; if (!input.parentNode) mutation.append(input); }); }));
    navigationLinks.forEach((link) => link.addEventListener('click', (event) => {
      if (link.matches('.sc21-sort-link')) {
        event.preventDefault();
        const key = link.dataset.sc21SortKey || 'name';
        serverOrder = key === serverOrderby && serverOrder === 'ASC' ? 'DESC' : 'ASC';
        serverOrderby = key;
        const url = canonicalUrl(window.location.href);
        url.searchParams.set('sc21_orderby', serverOrderby);
        url.searchParams.set('sc21_order', serverOrder.toLowerCase());
        window.history.replaceState(null, '', url.toString());
        sortRows();
        apply();
        return;
      }
      const url = canonicalUrl(link.href); returnFocus = validFocus(focusFromLink(link)); writeTransfer(returnFocus, { orderby: sortKeys.includes(url.searchParams.get('sc21_orderby')) ? url.searchParams.get('sc21_orderby') : serverOrderby, order: url.searchParams.get('sc21_order')?.toUpperCase() === 'DESC' ? 'DESC' : 'ASC' }, destinationFromUrl(url)); event.preventDefault(); window.location.href = url.toString();
    }));
    apply();
    restoreTransfer();
  }

  const settingsForm = document.querySelector('#sc21-general-settings-form');
  if (settingsForm) {
    const summary = settingsForm.querySelector('#sc21-settings-validation-summary');
    const fields = {
      school_name: { control: settingsForm.querySelector('#sc21-school-name'), message: 'Συμπληρώστε την ονομασία της σχολικής μονάδας.', maxLength: 150 },
      principal_name: { control: settingsForm.querySelector('#sc21-principal-name'), message: 'Το ονοματεπώνυμο διευθυντή / διευθύντριας είναι πολύ μεγάλο.', maxLength: 120 },
      admin_email: { control: settingsForm.querySelector('#sc21-admin-email'), message: 'Εισαγάγετε μια έγκυρη διεύθυνση email.', maxLength: 254 },
    };
    const baseDescriptions = new Map(Object.values(fields).map(({ control }) => [control, (control.getAttribute('aria-describedby') || '').split(/\s+/).filter((id) => id && id !== `${control.id}-error`)]));
    const syncDescriptions = (field) => {
      const ids = [...(baseDescriptions.get(field) || [])];
      if (settingsForm.querySelector(`#${field.id}-error`)) ids.push(`${field.id}-error`);
      if (ids.length) field.setAttribute('aria-describedby', ids.join(' ')); else field.removeAttribute('aria-describedby');
    };
    const clearField = (key) => {
      const field = fields[key]?.control; if (!field) return;
      field.removeAttribute('aria-invalid');
      settingsForm.querySelector(`#${field.id}-error`)?.remove();
      syncDescriptions(field);
    };
    const showField = (key, message) => {
      const field = fields[key]?.control; if (!field) return;
      const id = `${field.id}-error`; let error = settingsForm.querySelector(`#${id}`);
      if (!error) { error = document.createElement('span'); error.id = id; error.className = 'sc21-field-error'; field.insertAdjacentElement('afterend', error); }
      error.textContent = message; field.setAttribute('aria-invalid', 'true'); syncDescriptions(field);
    };
    const textLength = (value) => Array.from(String(value || '')).length;
    const validateSettings = (moveFocus) => {
      const errors = new Map();
      const school = fields.school_name.control; const principal = fields.principal_name.control; const email = fields.admin_email.control;
      if (!school.value.trim()) errors.set('school_name', fields.school_name.message);
		else if (textLength(school.value) > fields.school_name.maxLength) errors.set('school_name', 'Η ονομασία της σχολικής μονάδας δεν μπορεί να υπερβαίνει τους 150 χαρακτήρες.');
      if (textLength(principal.value) > fields.principal_name.maxLength) errors.set('principal_name', fields.principal_name.message);
		if (!email.value.trim()) errors.set('admin_email', 'Συμπληρώστε το email διεύθυνσης της σχολικής μονάδας.');
      else if (textLength(email.value) > fields.admin_email.maxLength) errors.set('admin_email', 'Η διεύθυνση email δεν μπορεί να υπερβαίνει τους 254 χαρακτήρες.');
      else if (email.value !== email.value.trim() || !isWordPressEmail(email.value)) errors.set('admin_email', fields.admin_email.message);
      Object.keys(fields).forEach(clearField); errors.forEach((message, key) => showField(key, message));
      if (summary) summary.hidden = errors.size === 0;
      settingsForm.dataset.sc21Validated = errors.size ? 'true' : '';
      if (errors.size && moveFocus) {
        const first = fields[errors.keys().next().value]?.control;
        if (first) { first.scrollIntoView({ block: 'nearest' }); first.focus({ preventScroll: true }); }
      }
      return errors.size === 0;
    };
    const editable = Object.values(fields).map(({ control }) => control).filter(Boolean);
    const snapshot = () => editable.map((control) => control.value);
    const initialSnapshot = snapshot();
    let submissionAccepted = false;
    let beforeUnloadAttached = false;
    const beforeUnload = (event) => { event.preventDefault(); event.returnValue = ''; };
    const syncProtection = () => {
      const dirty = snapshot().some((value, index) => value !== initialSnapshot[index]);
      const shouldProtect = !submissionAccepted && dirty;
      if (shouldProtect && !beforeUnloadAttached) { window.addEventListener('beforeunload', beforeUnload); beforeUnloadAttached = true; }
      if (!shouldProtect && beforeUnloadAttached) { window.removeEventListener('beforeunload', beforeUnload); beforeUnloadAttached = false; }
      return shouldProtect;
    };
    settingsForm.noValidate = true;
    settingsForm.addEventListener('submit', (event) => {
      if (!validateSettings(true)) { event.preventDefault(); syncProtection(); return; }
      submissionAccepted = true;
      syncProtection();
    });
    editable.forEach((control) => {
      const update = () => { if (settingsForm.dataset.sc21Validated === 'true' || (summary && !summary.hidden)) validateSettings(false); syncProtection(); };
      control.addEventListener('input', update);
      control.addEventListener('change', update);
    });
  }

  document.addEventListener('click', (event) => {
    const link = event.target.closest('a[href]');
    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    let url; try { url = new URL(link.href, window.location.origin); } catch (_) { return; }
    if (!isStaffUrl(url)) removeTransfer();
  });
  const openHelpAnchor = () => {
    if (!window.location.hash) return;
    let target; try { target = document.querySelector(window.location.hash); } catch (_) { return; }
    if (target instanceof HTMLDetailsElement) target.open = true;
  };
  openHelpAnchor();
  window.addEventListener('hashchange', openHelpAnchor);
  document.querySelectorAll('.sc21-copy-shortcode').forEach((button) => { const feedback = document.getElementById(button.getAttribute('aria-describedby') || '') || document.querySelector('#sc21-copy-feedback'); const originalLabel = button.textContent.trim(); button.addEventListener('click', async () => { try { await navigator.clipboard.writeText(button.dataset.sc21Copy || ''); button.textContent = 'Αντιγράφηκε'; if (feedback) { feedback.textContent = 'Το shortcode αντιγράφηκε.'; feedback.classList.remove('is-error'); } } catch (_) { button.textContent = originalLabel; if (feedback) { feedback.textContent = 'Δεν ήταν δυνατή η αντιγραφή. Μπορείτε να αντιγράψετε τον σύντομο κωδικό χειροκίνητα.'; feedback.classList.add('is-error'); } } }); });
  document.querySelectorAll('.sc21-status').forEach((status) => { status.title = status.textContent.trim(); });
  document.querySelectorAll('.sc21-staff-table td:last-child').forEach((cell) => cell.querySelectorAll('a, button').forEach((control) => { const label = control.textContent.trim(); control.title = label; control.classList.remove('button-link', 'button-link-delete'); control.classList.add('sc21-icon-action'); const icon = label.includes('Επεξεργασία') ? 'dashicons-edit' : label.includes('Απενεργοποίηση') ? 'dashicons-remove' : 'dashicons-yes'; control.innerHTML = '<span class="dashicons ' + icon + '" aria-hidden="true"></span><span>' + label + '</span>'; }));
  if (editor && window.HTMLDialogElement) {
    const dialog = document.createElement('dialog');
    dialog.className = 'sc21-staff-dialog';
    dialog.setAttribute('aria-labelledby', 'sc21-staff-editor-title');
    const close = editor.querySelector('.sc21-dialog-close');
    const cancel = editor.querySelector('.sc21-modal-footer-actions a');
		const deleteForm = editor.querySelector('.sc21-delete');
		const deleteConfirmation = editor.querySelector('.sc21-delete-confirmation');
		const deleteTitle = editor.querySelector('.sc21-delete-confirmation-title');
		const deleteName = deleteConfirmation?.querySelector('.sc21-delete-confirmation-name');
		const deleteCancel = deleteConfirmation?.querySelector('.sc21-delete-cancel');
		const deleteConfirm = deleteConfirmation?.querySelector('.sc21-delete-confirm');
    const confirmation = document.createElement('dialog');
    confirmation.className = 'sc21-unsaved-dialog';
    confirmation.setAttribute('aria-labelledby', 'sc21-unsaved-title');
    confirmation.setAttribute('aria-describedby', 'sc21-unsaved-message');
    confirmation.innerHTML = '<div class="sc21-unsaved-dialog-content"><h2 id="sc21-unsaved-title">Μη αποθηκευμένες αλλαγές</h2><p id="sc21-unsaved-message">Έχετε πραγματοποιήσει αλλαγές που δεν έχουν αποθηκευτεί. Αν κλείσετε τη φόρμα, οι αλλαγές αυτές θα χαθούν.</p></div><div class="sc21-unsaved-dialog-actions"><button type="button" class="button button-primary sc21-unsaved-continue">Συνέχεια επεξεργασίας</button><button type="button" class="button sc21-unsaved-discard">Απόρριψη αλλαγών</button></div>';
    const continueEditing = confirmation.querySelector('.sc21-unsaved-continue');
    const discardChanges = confirmation.querySelector('.sc21-unsaved-discard');
    let confirmationOpen = false;
    let dismissalFocus = null;
		let deleteConfirmationOpen = false;
		let deleteFocus = null;
		let deleteSubmissionConfirmed = false;
    const isVisible = (element) => Boolean(element && !element.hidden && !element.closest('[hidden]') && element.getClientRects().length);
    const trapFocus = (container) => container.addEventListener('keydown', (event) => {
      if (event.key !== 'Tab') return;
      const controls = [...container.querySelectorAll('a[href], button:not([disabled]), input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled])')].filter(isVisible);
      const index = controls.indexOf(document.activeElement);
      if (event.shiftKey && index === 0) { event.preventDefault(); controls[controls.length - 1]?.focus(); }
      if (!event.shiftKey && index === controls.length - 1) { event.preventDefault(); controls[0]?.focus(); }
    });
    const closeEditor = () => { editorProtection?.allowNavigation(); dialog.close(); };
		const closeDeleteConfirmation = () => {
			if (!deleteConfirmationOpen) return;
			deleteConfirmationOpen = false;
			deleteConfirmation.hidden = true;
			if (deleteTitle) deleteTitle.hidden = true;
			editor.classList.remove('is-delete-confirming');
			dialog.setAttribute('aria-labelledby', 'sc21-staff-editor-title');
			if (isVisible(deleteFocus)) { try { deleteFocus.focus({ preventScroll: true }); } catch (_) { deleteFocus.focus(); } }
		};
		const requestDelete = () => {
			if (!deleteConfirmation || deleteConfirmationOpen) return;
			deleteConfirmationOpen = true;
			deleteFocus = deleteForm?.querySelector('button') || document.activeElement;
			if (deleteName) deleteName.textContent = deleteConfirmation.dataset.sc21DeleteName || '';
			if (deleteTitle) deleteTitle.hidden = false;
			deleteConfirmation.hidden = false;
			editor.classList.add('is-delete-confirming');
			dialog.setAttribute('aria-labelledby', 'sc21-delete-confirmation-title');
			deleteCancel?.focus();
		};
    const requestDismissal = () => {
      if (!editorProtection?.isDirty()) { closeEditor(); return; }
      if (confirmationOpen) return;
      confirmationOpen = true;
      dismissalFocus = document.activeElement;
      confirmation.showModal();
      continueEditing?.focus();
    };
    dialog.append(editor);
    document.body.append(dialog, confirmation);
    trapFocus(dialog);
    trapFocus(confirmation);
    dialog.showModal();
    const first = dialog.querySelector('input:not([type="hidden"]), select'); if (first) first.focus();
    if (close) close.addEventListener('click', () => {
      if (deleteConfirmationOpen) { closeDeleteConfirmation(); return; }
      requestDismissal();
    });
    if (cancel) cancel.addEventListener('click', (event) => { event.preventDefault(); event.stopImmediatePropagation(); requestDismissal(); }, true);
		dialog.addEventListener('cancel', (event) => { if (deleteConfirmationOpen) { event.preventDefault(); closeDeleteConfirmation(); return; } if (editorProtection?.isDirty()) { event.preventDefault(); requestDismissal(); } });
    confirmation.addEventListener('cancel', (event) => { event.preventDefault(); window.requestAnimationFrame(() => confirmation.close('continue')); });
    continueEditing?.addEventListener('click', () => confirmation.close('continue'));
    discardChanges?.addEventListener('click', () => confirmation.close('discard'));
    confirmation.addEventListener('close', () => {
      confirmationOpen = false;
      editorProtection?.isDirty();
      if (confirmation.returnValue === 'discard') { closeEditor(); return; }
      if (isVisible(dismissalFocus)) { try { dismissalFocus.focus({ preventScroll: true }); } catch (_) { dismissalFocus.focus(); } }
    });
		if (deleteForm) {
			deleteForm.onsubmit = null;
			deleteForm.addEventListener('submit', (event) => { event.preventDefault(); requestDelete(); });
		}
		deleteCancel?.addEventListener('click', closeDeleteConfirmation);
		deleteConfirm?.addEventListener('click', () => {
			if (!deleteForm || !deleteConfirmationOpen || deleteSubmissionConfirmed) return;
			deleteSubmissionConfirmed = true;
			deleteConfirm.disabled = true;
			editorProtection?.allowNavigation();
			deleteForm.submit();
		});
    dialog.addEventListener('close', () => { if (!workflow) return; editorProtection?.allowNavigation(); workflow.writeTransfer(workflow.returnFocus()); window.location.href = workflow.returnToStaff().toString(); });
  }
})();
