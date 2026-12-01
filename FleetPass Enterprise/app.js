(() => {
  const basePath = (window.FLEETPASS_BASE || '').replace(/\/$/, '');
  const routeUrl = (path) => `${basePath}${path}`;
  const apiUrl = routeUrl('/api.php');
  const state = { csrfToken: '', user: null, databaseReady: false };

  const text = (value) => String(value ?? '').trim();
  const escapeHtml = (value) => text(value).replace(/[&<>"']/g, (char) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
  }[char]));
  const pagePath = window.location.pathname.toLowerCase();

  function showMessage(message, type = 'success') {
    let region = document.getElementById('fleetpass-message-region');
    if (!region) {
      region = document.createElement('div');
      region.id = 'fleetpass-message-region';
      region.setAttribute('role', 'status');
      region.style.cssText = 'position:fixed;right:16px;bottom:16px;z-index:99999;display:grid;gap:8px;max-width:min(420px,calc(100vw - 32px));';
      document.body.appendChild(region);
    }
    const item = document.createElement('div');
    item.textContent = message;
    item.style.cssText = `padding:12px 16px;border-radius:8px;color:#fff;background:${type === 'error' ? '#b42318' : '#14532d'};box-shadow:0 6px 24px #0002;font:500 14px/1.45 Inter, sans-serif;`;
    region.appendChild(item);
    window.setTimeout(() => item.remove(), 6000);
  }

  function showDatabaseNotice(message) {
    if (document.getElementById('fleetpass-database-notice')) return;
    const notice = document.createElement('div');
    notice.id = 'fleetpass-database-notice';
    notice.setAttribute('role', 'alert');
    notice.style.cssText = 'position:fixed;left:16px;right:16px;bottom:16px;z-index:99990;padding:12px 16px;border-radius:8px;background:#fff4e5;color:#663c00;border:1px solid #f4c27a;font:500 14px/1.5 Inter,sans-serif;box-shadow:0 6px 24px #0002;';
    notice.textContent = message;
    document.body.appendChild(notice);
  }

  async function api(action, payload, method = 'GET') {
    const options = { method, credentials: 'same-origin', headers: { Accept: 'application/json' } };
    const url = new URL(`${apiUrl}?action=${encodeURIComponent(action)}`, window.location.href);
    if (method !== 'GET') {
      if (!state.csrfToken) {
        await loadSession();
      }
      options.headers['Content-Type'] = 'application/json';
      options.headers['X-CSRF-Token'] = state.csrfToken;
      options.body = JSON.stringify(payload || {});
    } else if (payload) {
      Object.entries(payload).forEach(([key, value]) => {
        if (value !== null && value !== undefined) url.searchParams.set(key, String(value));
      });
    }
    const response = await fetch(url.toString(), options);
    let result;
    try {
      result = await response.json();
    } catch {
      throw new Error('Respons server tidak dapat dibaca.');
    }
    if (!response.ok) throw new Error(result.error || 'Permintaan gagal.');
    return result;
  }

  async function loadSession() {
    const result = await api('session');
    state.csrfToken = result.csrfToken || '';
    state.user = result.user || null;
    state.databaseReady = true;
    return result;
  }

  function routeAfterLogin(user) {
    const next = new URLSearchParams(window.location.search).get('next');
    if (next && next.startsWith('/') && !next.startsWith('//')) {
      window.location.assign(next);
    } else if (['admin', 'station_staff'].includes(user.role)) {
      window.location.assign(routeUrl('/admin/dashboard/'));
    } else {
      window.location.assign(routeUrl('/customer/booking/'));
    }
  }

  function labeledField(labelText, selector = 'input, select, textarea') {
    const label = Array.from(document.querySelectorAll('label'))
      .find((item) => item.textContent.toLowerCase().includes(labelText.toLowerCase()));
    if (!label) return null;
    let node = label;
    for (let depth = 0; depth < 5 && node; depth += 1, node = node.parentElement) {
      const field = node.querySelector(selector);
      if (field) return field;
    }
    return null;
  }

  function addSection(title) {
    const section = document.createElement('section');
    section.className = 'fleetpass-live-data bg-white border border-slate-200 rounded-xl p-6 shadow-sm';
    const heading = document.createElement('h2');
    heading.textContent = title;
    heading.className = 'mb-5 text-lg font-semibold text-slate-900';
    section.appendChild(heading);
    const host = document.getElementById('fleetpass-page-content') || document.querySelector('main') || document.body;
    host.appendChild(section);
    return section;
  }

  function addEmptyState(container, title, description, actionLabel, actionPath) {
    const empty = document.createElement('div');
    empty.className = 'flex flex-col items-center justify-center gap-3 py-10 text-center';
    const icon = document.createElement('span');
    icon.className = 'material-symbols-outlined text-4xl text-slate-400';
    icon.textContent = 'inbox';
    const heading = document.createElement('h3');
    heading.className = 'text-base font-semibold text-slate-800';
    heading.textContent = title;
    const detail = document.createElement('p');
    detail.className = 'max-w-xl text-sm text-slate-600';
    detail.textContent = description;
    empty.append(icon, heading, detail);
    if (actionLabel && actionPath) {
      const link = document.createElement('a');
      link.className = 'mt-2 inline-flex min-h-11 items-center justify-center rounded-lg bg-blue-900 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800';
      link.href = actionPath.startsWith('#') ? actionPath : routeUrl(actionPath);
      link.textContent = actionLabel;
      empty.appendChild(link);
    }
    container.appendChild(empty);
    return empty;
  }

  function addField(form, labelText, input, required = false) {
    const wrapper = document.createElement('label');
    wrapper.className = 'grid w-full max-w-sm gap-1.5 text-sm font-semibold';
    wrapper.append(document.createTextNode(labelText));
    input.required = required;
    input.className = 'min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-200';
    wrapper.appendChild(input);
    form.appendChild(wrapper);
  }

  function addActionButton(container, label, action, id) {
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = label;
    button.className = 'min-h-11 rounded-lg bg-blue-900 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800';
    if (id) button.dataset.id = id;
    button.dataset.action = action;
    container.appendChild(button);
    return button;
  }

  async function connectRegistration() {
    const form = document.getElementById('registrationForm');
    if (!form) return;
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      const password = document.getElementById('password')?.value || '';
      if (password !== (document.getElementById('confirmPassword')?.value || '')) {
        showMessage('Konfirmasi kata sandi tidak cocok.', 'error');
        return;
      }
      const roleValue = form.querySelector('[name="role"]:checked')?.value;
      try {
        const result = await api('register', {
          fullName: document.getElementById('fullName')?.value,
          city: document.getElementById('city')?.value,
          email: document.getElementById('email')?.value,
          phone: document.getElementById('phone')?.value,
          password,
          role: roleValue === 'driver' ? 'driver' : 'customer',
          termsAccepted: document.getElementById('termsCheckbox')?.checked,
        }, 'POST');
        state.user = result.user;
        showMessage(result.message);
        window.setTimeout(() => routeAfterLogin(result.user), 500);
      } catch (error) {
        showMessage(error.message, 'error');
      }
    });
  }

  async function connectLogin() {
    const form = document.querySelector('form');
    const identity = document.getElementById('identity-input');
    const password = document.getElementById('password-input');
    if (!identity || !password || !form) return;
    identity.value = '';
    password.value = '';
    document.getElementById('toggle-password')?.addEventListener('click', () => {
      password.type = password.type === 'password' ? 'text' : 'password';
      const icon = document.getElementById('eye-icon');
      if (icon) icon.textContent = password.type === 'password' ? 'visibility' : 'visibility_off';
    });
    const errorHeading = Array.from(document.querySelectorAll('span'))
      .find((item) => item.textContent.trim() === 'Kredensial Tidak Sesuai');
    if (errorHeading?.parentElement?.parentElement) {
      errorHeading.parentElement.parentElement.style.display = 'none';
    }
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      try {
        const result = await api('login', {
          identity: identity.value,
          password: password.value,
        }, 'POST');
        state.user = result.user;
        showMessage(result.message);
        window.setTimeout(() => routeAfterLogin(result.user), 350);
      } catch (error) {
        showMessage(error.message, 'error');
      }
    });
  }

  function renderProfile(user) {
    const roleName = ({
      customer: 'Pelanggan',
      driver: 'Mitra Pengemudi',
      admin: 'Administrator',
      station_staff: 'Petugas Pool',
    }[user?.role] || 'Pengguna');
    document.querySelectorAll('[data-app-user-name]').forEach((element) => {
      element.textContent = user?.full_name || 'Belum masuk';
    });
    document.querySelectorAll('[data-app-user-role]').forEach((element) => {
      element.textContent = user ? roleName : 'Silakan masuk';
    });
    const initials = (user?.full_name || 'FP')
      .split(/\s+/)
      .filter(Boolean)
      .slice(0, 2)
      .map((part) => part[0].toLocaleUpperCase())
      .join('');
    document.querySelectorAll('[data-app-user-initials]').forEach((element) => {
      element.textContent = initials;
    });
    document.querySelectorAll('[data-booking-user-name]').forEach((element) => {
      element.textContent = user ? `Akun pemesan: ${user.full_name}` : 'Masuk untuk mengajukan reservasi.';
    });
  }

  async function connectFleetReadiness() {
    const unitCount = document.querySelector('[data-readiness-count]')
      || Array.from(document.querySelectorAll('body *'))
        .find((element) => element.childElementCount === 0 && /^\d+\/\d+ Unit$/.test(element.textContent.trim()));
    const readiness = document.querySelector('[data-readiness-percent]')
      || Array.from(document.querySelectorAll('body *'))
        .find((element) => element.childElementCount === 0 && /^\d+% Siap$/.test(element.textContent.trim()));
    if (!unitCount || !readiness) return;

    try {
      const { vehicles } = await api('vehicles');
      const available = vehicles.filter((vehicle) => vehicle.status === 'available').length;
      const percent = vehicles.length ? Math.round((available / vehicles.length) * 100) : 0;
      unitCount.textContent = `${available}/${vehicles.length} Unit`;
      readiness.textContent = `${percent}% Siap`;
      const progress = document.querySelector('[data-readiness-progress]');
      if (progress) progress.style.width = `${percent}%`;
    } catch (error) {
      showMessage(error.message, 'error');
    }
  }

  function connectAppShell() {
    const sidebar = document.getElementById('app-sidebar');
    const toggle = document.getElementById('app-menu-toggle');
    const backdrop = document.getElementById('app-mobile-backdrop');

    if (sidebar && toggle && backdrop) {
      const close = () => {
        sidebar.classList.remove('is-open');
        backdrop.hidden = true;
        document.body.classList.remove('app-menu-open');
        toggle.setAttribute('aria-expanded', 'false');
      };
      const open = () => {
        sidebar.classList.add('is-open');
        backdrop.hidden = false;
        document.body.classList.add('app-menu-open');
        toggle.setAttribute('aria-expanded', 'true');
      };

      toggle.addEventListener('click', open);
      backdrop.addEventListener('click', close);
      sidebar.addEventListener('click', (event) => {
        if (event.target instanceof Element && event.target.closest('a')) close();
      });
      document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') close();
      });
    }

    document.querySelectorAll('.app-page-content table').forEach((table) => {
      if (table.closest('.app-table-scroll, .overflow-x-auto, .overflow-x-scroll')) return;
      const wrapper = document.createElement('div');
      wrapper.className = 'app-table-scroll';
      wrapper.setAttribute('role', 'region');
      wrapper.setAttribute('aria-label', 'Tabel data, geser horizontal untuk melihat semua kolom');
      wrapper.tabIndex = 0;
      table.parentNode.insertBefore(wrapper, table);
      wrapper.appendChild(table);
    });
  }

  async function connectAppShellData() {
    const badge = document.querySelector('[data-pending-approval-count]');
    const notificationBadge = document.querySelector('[data-notification-count]');
    if (notificationBadge && state.user) {
      try {
        const { count } = await api('notification_count');
        notificationBadge.textContent = String(count);
        notificationBadge.hidden = count === 0;
      } catch (error) {
        showMessage(error.message, 'error');
      }
    }
    if (!badge || !state.user || !['admin', 'station_staff'].includes(state.user.role)) return;
    try {
      const { approvals } = await api('approvals');
      badge.textContent = String(approvals.length);
      badge.hidden = approvals.length === 0;
    } catch (error) {
      showMessage(error.message, 'error');
    }
  }

  async function connectBookingForm() {
    const select = document.getElementById('unit-select');
    if (!select) return;
    const contact = document.getElementById('kontak-wa');
    const destination = labeledField('Lokasi Tujuan', 'input');
    const reference = labeledField('Catatan / Referensi Booking', 'input');
    const purpose = labeledField('Keperluan Perjalanan', 'textarea');
    const passengersField = labeledField('Jumlah Penumpang', 'input');
    const addonsField = labeledField('Layanan Tambahan', 'input');
    if (destination) destination.value = '';
    if (reference) reference.value = '';
    if (purpose) purpose.value = '';
    if (passengersField) passengersField.value = '';
    if (addonsField) addonsField.value = '';

    let driverCheckbox = document.getElementById('driver-requirement');
    if (!driverCheckbox) {
      const driverLabel = document.createElement('label');
      driverLabel.className = 'flex min-h-11 items-center gap-3 text-sm text-slate-700';
      driverCheckbox = document.createElement('input');
      driverCheckbox.type = 'checkbox';
      driverCheckbox.id = 'driver-requirement';
      driverCheckbox.className = 'h-5 w-5';
      driverLabel.append(driverCheckbox, document.createTextNode('Sertakan pengemudi'));
      passengersField?.parentElement?.appendChild(driverLabel);
    }

    let categorySelect = document.getElementById('booking-category');
    if (!categorySelect) {
      categorySelect = document.createElement('select');
      [
        ['personal', 'Pribadi / keluarga'],
        ['business', 'Operasional bisnis'],
        ['event', 'Acara / event'],
        ['intercity', 'Drop-off antarkota'],
        ['long_term', 'Sewa jangka panjang'],
      ].forEach(([value, label]) => categorySelect.add(new Option(label, value)));
      const categoryHost = destination?.parentElement;
      if (categoryHost) addField(categoryHost, 'Kategori penggunaan', categorySelect);
    }

    const start = labeledField('Waktu Berangkat', 'input');
    const end = labeledField('Waktu Kembali', 'input');
    const conflictCard = document.getElementById('collision-alert-card');
    const conflictMessage = document.querySelector('[data-conflict-message]');
    const recommendationPanel = document.getElementById('fleet-recommendations');
    const recommendationList = document.getElementById('fleet-recommendation-list');
    const vehiclesById = new Map();
    const showRecommendationEmptyState = (title, description) => {
      if (!recommendationList) return;
      recommendationList.replaceChildren();
      addEmptyState(recommendationList, title, description);
    };
    showRecommendationEmptyState('Pilih unit dan jadwal', 'Ketersediaan unit akan diperiksa berdasarkan jadwal yang dipilih.');

    try {
      const { vehicles } = await api('vehicles');
      select.replaceChildren(new Option('Pilih unit tersedia', ''));
      vehicles.filter((vehicle) => ['available', 'reserved'].includes(vehicle.status)).forEach((vehicle) => {
        vehiclesById.set(String(vehicle.id), vehicle);
        const label = `${vehicle.make} ${vehicle.model}${vehicle.trim_name ? ` ${vehicle.trim_name}` : ''} — ${vehicle.plate_number}`;
        select.add(new Option(label, vehicle.id));
      });
      if (select.options.length === 1) {
        select.options[0].textContent = 'Belum ada unit tersedia. Silakan hubungi administrator.';
        select.disabled = true;
      }
      showRecommendationEmptyState(
        vehicles.length ? 'Pilih unit dan jadwal' : 'Belum ada data armada',
        vehicles.length ? 'Ketersediaan unit akan diperiksa berdasarkan jadwal yang dipilih.' : 'Belum ada unit armada yang dapat dipilih.'
      );
    } catch (error) {
      showMessage(error.message, 'error');
    }

    if (start) {
      start.type = 'datetime-local';
      start.value = '';
    }
    if (end) {
      end.type = 'datetime-local';
      end.value = '';
    }

    const checkAvailability = async () => {
      if (!recommendationList) return;
      if (conflictCard) conflictCard.hidden = true;
      if (!select.value || !start?.value || !end?.value) {
        showRecommendationEmptyState(
          vehiclesById.size ? 'Pilih unit dan jadwal' : 'Belum ada data armada',
          vehiclesById.size ? 'Ketersediaan unit akan diperiksa berdasarkan jadwal yang dipilih.' : 'Belum ada unit armada yang dapat dipilih.'
        );
        return;
      }
      if (end.value <= start.value) {
        showRecommendationEmptyState('Rentang waktu belum valid', 'Waktu kembali harus setelah waktu berangkat.');
        return;
      }
      try {
        const result = await api('availability', {
          vehicleId: select.value,
          startsAt: start.value,
          endsAt: end.value,
        });
        if (!result.conflict) {
          showRecommendationEmptyState('Unit tersedia', 'Jadwal unit yang dipilih tidak berbenturan dengan reservasi aktif.');
          return;
        }
        if (conflictCard) conflictCard.hidden = false;
        if (conflictMessage) conflictMessage.textContent = result.reason || 'Unit tidak tersedia pada rentang waktu yang dipilih.';
        if (recommendationPanel) recommendationPanel.hidden = false;
        const candidates = [...vehiclesById.values()].filter((vehicle) => String(vehicle.id) !== String(select.value));
        const availability = await Promise.all(candidates.map(async (vehicle) => {
          const item = await api('availability', {
            vehicleId: vehicle.id,
            startsAt: start.value,
            endsAt: end.value,
          });
          return item.conflict ? null : vehicle;
        }));
        const availableVehicles = availability.filter(Boolean);
        recommendationList.replaceChildren();
        if (!availableVehicles.length) {
          addEmptyState(recommendationList, 'Belum ada unit alternatif', 'Tidak ada unit lain yang bebas pada jadwal tersebut.');
          return;
        }
        availableVehicles.forEach((vehicle) => {
          const row = document.createElement('div');
          row.className = 'flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 py-4';
          const details = document.createElement('div');
          details.className = 'grid gap-1';
          const title = document.createElement('strong');
          title.className = 'text-sm font-semibold text-slate-900';
          title.textContent = `${vehicle.make} ${vehicle.model}${vehicle.trim_name ? ` ${vehicle.trim_name}` : ''}`;
          const plate = document.createElement('span');
          plate.className = 'text-sm text-slate-600';
          plate.textContent = vehicle.plate_number;
          details.append(title, plate);
          const button = document.createElement('button');
          button.type = 'button';
          button.className = 'min-h-11 rounded-lg border border-blue-900 px-4 py-2 text-sm font-semibold text-blue-900 hover:bg-blue-50';
          button.textContent = 'Pilih unit';
          button.addEventListener('click', () => {
            select.value = String(vehicle.id);
            checkAvailability();
          });
          row.append(details, button);
          recommendationList.appendChild(row);
        });
      } catch (error) {
        showMessage(error.message, 'error');
      }
    };

    select.addEventListener('change', checkAvailability);
    start?.addEventListener('change', checkAvailability);
    end?.addEventListener('change', checkAvailability);
    document.getElementById('reservation-form')?.addEventListener('reset', () => {
      window.setTimeout(() => {
        if (conflictCard) conflictCard.hidden = true;
        showRecommendationEmptyState(
          vehiclesById.size ? 'Pilih unit dan jadwal' : 'Belum ada data armada',
          vehiclesById.size ? 'Ketersediaan unit akan diperiksa berdasarkan jadwal yang dipilih.' : 'Belum ada unit armada yang dapat dipilih.'
        );
      }, 0);
    });

    const submit = Array.from(document.querySelectorAll('button'))
      .find((button) => button.textContent.includes('Konfirmasi & Ajukan Pemesanan'));
    const saveDraft = Array.from(document.querySelectorAll('button'))
      .find((button) => button.textContent.includes('Simpan Draft'));
    const send = async (draft) => {
      try {
        const user = state.user || (await loadSession()).user;
        if (!user) {
          const next = encodeURIComponent(`${window.location.pathname}`);
          window.location.assign(`${routeUrl('/auth/login/')}?next=${next}`);
          return;
        }
        const passengerText = passengersField?.value || '';
        const passengers = Number.parseInt(passengerText, 10);
        const addonText = addonsField?.value || '';
        const result = await api('reservation_create', {
          draft,
          vehicleId: select.value || null,
          startsAt: start?.value || '',
          endsAt: end?.value || '',
          contactWhatsapp: contact?.value || state.user?.phone || '',
          destination: destination?.value || '',
          referenceNote: reference?.value || '',
          purpose: purpose?.value || '',
          passengerCount: Number.isFinite(passengers) ? passengers : null,
          requiresDriver: driverCheckbox.checked,
          category: categorySelect.value,
          addons: addonText.split(/[,&]/).map((part) => part.trim()).filter(Boolean),
        }, 'POST');
        showMessage(`Reservasi ${result.bookingCode} tersimpan.`);
        window.setTimeout(() => window.location.assign(routeUrl('/customer/booking/')), 700);
      } catch (error) {
        showMessage(error.message, 'error');
      }
    };
    submit?.addEventListener('click', (event) => {
      event.preventDefault();
      send(false);
    });
    saveDraft?.addEventListener('click', (event) => {
      event.preventDefault();
      send(true);
    });
  }

  async function connectReservationList() {
    if (!pagePath.includes('/customer/booking/') || pagePath.includes('/new/')) return;
    let user;
    try {
      user = state.user || (await loadSession()).user;
      if (!user) return;
      const { reservations } = await api('reservations');
      const section = addSection('Reservasi Saya');
      if (!reservations.length) {
        addEmptyState(section, 'Tidak ada reservasi aktif', 'Reservasi yang Anda ajukan akan tampil di halaman ini.', 'Ajukan reservasi', '/customer/booking/new/');
      }
      reservations.forEach((reservation) => {
        const card = document.createElement('article');
        card.style.cssText = 'padding:14px 0;border-top:1px solid #d5deeb;display:grid;gap:8px;';
        const vehicle = [reservation.make, reservation.model, reservation.plate_number].filter(Boolean).join(' · ') || 'Unit belum dipilih';
        card.innerHTML = `<strong>${escapeHtml(reservation.booking_code)} · ${escapeHtml(reservation.status)}</strong>
          <span>${escapeHtml(vehicle)}</span>
          <span>${escapeHtml(reservation.starts_at || 'Tanggal belum ditentukan')} → ${escapeHtml(reservation.ends_at || '')}</span>
          <span>${escapeHtml(reservation.destination || 'Tujuan belum diisi')} · Estimasi Rp ${Number(reservation.estimated_total || 0).toLocaleString('id-ID')}</span>`;
        if (['draft', 'pending_approval', 'awaiting_payment', 'confirmed'].includes(reservation.status) &&
            user.role === 'customer') {
          addActionButton(card, 'Batalkan reservasi', 'cancel-reservation', reservation.id);
        }
        if (reservation.status === 'awaiting_payment' && user.role === 'customer') {
          addActionButton(card, 'Catat pembayaran', 'create-payment', reservation.id);
        }
        if (reservation.status === 'confirmed' && user.role === 'customer') {
          const form = document.createElement('form');
          form.style.cssText = 'display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin-top:8px;';
          const newStart = document.createElement('input');
          newStart.type = 'datetime-local';
          addField(form, 'Jadwal baru mulai', newStart, true);
          const newEnd = document.createElement('input');
          newEnd.type = 'datetime-local';
          addField(form, 'Jadwal baru selesai', newEnd, true);
          const reason = document.createElement('input');
          reason.placeholder = 'Alasan perubahan';
          addField(form, 'Alasan', reason, true);
          const submit = document.createElement('button');
          submit.type = 'submit';
          submit.textContent = 'Ajukan reschedule';
          submit.style.cssText = 'padding:9px 12px;border:0;border-radius:6px;background:#1647a5;color:#fff;cursor:pointer;';
          form.appendChild(submit);
          form.addEventListener('submit', async (event) => {
            event.preventDefault();
            try {
              await api('reservation_reschedule', {
                id: reservation.id,
                startsAt: newStart.value,
                endsAt: newEnd.value,
                reason: reason.value,
              }, 'POST');
              showMessage('Permintaan perubahan jadwal tersimpan.');
              window.setTimeout(() => window.location.reload(), 500);
            } catch (error) {
              showMessage(error.message, 'error');
            }
          });
          card.appendChild(form);
        }
        section.appendChild(card);
      });
    } catch (error) {
      showMessage(error.message, 'error');
    }
  }

  async function connectApprovalList() {
    if (!pagePath.includes('/admin/approvals/')) return;
    try {
      const user = state.user || (await loadSession()).user;
      if (!user || !['admin', 'station_staff'].includes(user.role)) return;
      const [{ approvals }, { payments }, { reschedules }] = await Promise.all([
        api('approvals'),
        api('payments'),
        api('reschedules'),
      ]);
      const section = addSection('Antrean Persetujuan');
      if (!approvals.length) addEmptyState(section, 'Tidak ada reservasi menunggu persetujuan', 'Reservasi akan muncul di sini setelah pelanggan mengajukannya.', 'Buka pengajuan reservasi', '/customer/booking/new/');
      approvals.forEach((item) => {
        const card = document.createElement('article');
        card.style.cssText = 'padding:14px 0;border-top:1px solid #d5deeb;display:grid;gap:8px;';
        const vehicle = [item.make, item.model, item.plate_number].filter(Boolean).join(' · ') || 'Unit belum ditentukan';
        card.innerHTML = `<strong>${escapeHtml(item.booking_code)} · ${escapeHtml(item.customer_name)}</strong>
          <span>${escapeHtml(vehicle)} · ${escapeHtml(item.starts_at)} — ${escapeHtml(item.ends_at)}</span>
          <span>${escapeHtml(item.destination || 'Tujuan belum dicatat')} · Estimasi Rp ${Number(item.estimated_total || 0).toLocaleString('id-ID')}</span>`;
        addActionButton(card, 'Setujui', 'approve-reservation', item.id);
        addActionButton(card, 'Tolak', 'reject-reservation', item.id);
        section.appendChild(card);
      });
      const scheduleSection = document.createElement('div');
      scheduleSection.style.cssText = 'margin-top:22px;';
      scheduleSection.innerHTML = '<h3 class="mb-3 text-base font-semibold">Perubahan jadwal menunggu keputusan</h3>';
      if (!reschedules.length) addEmptyState(scheduleSection, 'Tidak ada permintaan perubahan jadwal', 'Permintaan perubahan jadwal akan tampil di sini.');
      reschedules.forEach((item) => {
        const row = document.createElement('div');
        row.style.cssText = 'padding:10px 0;border-top:1px solid #d5deeb;display:flex;gap:12px;align-items:center;flex-wrap:wrap;';
        row.innerHTML = `<span>${escapeHtml(item.booking_code)} · ${escapeHtml(item.customer_name)} · ${escapeHtml(item.proposed_starts_at)} — ${escapeHtml(item.proposed_ends_at)} · ${escapeHtml(item.reason)}</span>`;
        addActionButton(row, 'Setujui jadwal baru', 'approve-reschedule', item.id);
        addActionButton(row, 'Tolak jadwal baru', 'reject-reschedule', item.id);
        scheduleSection.appendChild(row);
      });
      section.appendChild(scheduleSection);
      const pendingPayments = payments.filter((payment) => payment.status === 'pending');
      const paymentSection = document.createElement('div');
      paymentSection.style.cssText = 'margin-top:22px;';
      paymentSection.innerHTML = '<h3 class="mb-3 text-base font-semibold">Pembayaran menunggu verifikasi</h3>';
      if (!pendingPayments.length) addEmptyState(paymentSection, 'Tidak ada pembayaran menunggu verifikasi', 'Pembayaran yang perlu diperiksa akan tampil di sini.');
      pendingPayments.forEach((payment) => {
        const row = document.createElement('div');
        row.style.cssText = 'padding:10px 0;border-top:1px solid #d5deeb;display:flex;gap:12px;align-items:center;flex-wrap:wrap;';
        row.innerHTML = `<span>${escapeHtml(payment.booking_code)} · ${escapeHtml(payment.customer_name)} · Rp ${Number(payment.amount).toLocaleString('id-ID')} · ${escapeHtml(payment.method)}</span>`;
        addActionButton(row, 'Konfirmasi pembayaran', 'confirm-payment', payment.id);
        paymentSection.appendChild(row);
      });
      section.appendChild(paymentSection);
    } catch (error) {
      showMessage(error.message, 'error');
    }
  }

  async function connectDashboard() {
    if (!pagePath.includes('/admin/dashboard/')) return;
    try {
      const user = state.user || (await loadSession()).user;
      if (!user || !['admin', 'station_staff'].includes(user.role)) return;
      const [{ stats }, { reservations }] = await Promise.all([api('dashboard'), api('reservations')]);
      const section = addSection('Ringkasan Operasional');
      const metrics = document.createElement('div');
      metrics.className = 'grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4';
      [
        ['Unit tersedia', Number(stats.available_vehicles), 'directions_car'],
        ['Dalam servis', Number(stats.vehicles_in_maintenance), 'build'],
        ['Menunggu persetujuan', Number(stats.pending_reservations), 'approval_delegation'],
        ['Sewa berjalan', Number(stats.active_rentals), 'key'],
      ].forEach(([label, value, icon]) => {
        const card = document.createElement('article');
        card.className = 'rounded-lg border border-slate-200 bg-slate-50 p-4';
        card.innerHTML = `<span class="material-symbols-outlined text-blue-900">${escapeHtml(icon)}</span><p class="mt-2 text-sm text-slate-600">${escapeHtml(label)}</p><strong class="text-2xl text-slate-900">${Number(value).toLocaleString('id-ID')}</strong>`;
        metrics.appendChild(card);
      });
      const revenue = document.createElement('p');
      revenue.className = 'mt-4 text-sm text-slate-700';
      revenue.textContent = `Pembayaran terverifikasi: Rp ${Number(stats.paid_total).toLocaleString('id-ID')}`;
      section.append(metrics, revenue);
      const bookings = addSection('Reservasi Terbaru');
      if (!reservations.length) {
        addEmptyState(bookings, 'Belum ada reservasi', 'Reservasi baru akan tampil di sini setelah diajukan.', 'Buka pengajuan reservasi', '/customer/booking/new/');
      }
      reservations.slice(0, 10).forEach((item) => {
        const row = document.createElement('article');
        row.className = 'grid gap-1 border-t border-slate-100 py-4 sm:grid-cols-2';
        row.innerHTML = `<strong>${escapeHtml(item.booking_code)} · ${escapeHtml(item.customer_name)}</strong><span>${escapeHtml([item.make, item.model, item.plate_number].filter(Boolean).join(' · ') || 'Unit belum dipilih')}</span><span>${escapeHtml(item.status)}</span><span>${escapeHtml(item.starts_at || 'Jadwal belum ditentukan')} — ${escapeHtml(item.ends_at || '')}</span>`;
        bookings.appendChild(row);
      });
    } catch (error) {
      showMessage(error.message, 'error');
    }
  }

  async function connectReports() {
    if (!pagePath.includes('/admin/reports/')) return;
    const user = state.user || (await loadSession()).user;
    if (!user || !['admin', 'station_staff'].includes(user.role)) return;
    const { summary, paid_total: paidTotal, reservations } = await api('reports');
    const section = addSection('Ringkasan Laporan');
    const metrics = document.createElement('div');
    metrics.className = 'grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5';
    [
      ['Total reservasi', Number(summary.reservation_count)],
      ['Reservasi selesai', Number(summary.completed_count || 0)],
      ['Dibatalkan', Number(summary.cancelled_count || 0)],
      ['Nilai reservasi', `Rp ${Number(summary.rental_value).toLocaleString('id-ID')}`],
      ['Pembayaran terverifikasi', `Rp ${Number(paidTotal).toLocaleString('id-ID')}`],
    ].forEach(([label, value]) => {
      const card = document.createElement('article');
      card.className = 'rounded-lg border border-slate-200 bg-slate-50 p-4';
      const title = document.createElement('p');
      title.className = 'text-sm text-slate-600';
      title.textContent = label;
      const number = document.createElement('strong');
      number.className = 'mt-2 block text-xl text-slate-900';
      number.textContent = String(value);
      card.append(title, number);
      metrics.appendChild(card);
    });
    section.appendChild(metrics);
    const records = addSection('Riwayat Reservasi');
    if (!reservations.length) addEmptyState(records, 'Belum ada data laporan', 'Data laporan akan tersedia setelah transaksi dan reservasi tercatat.', 'Buka pengajuan reservasi', '/customer/booking/new/');
    reservations.forEach((item) => {
      const row = document.createElement('div');
      row.className = 'border-t border-slate-100 py-3 text-sm text-slate-700';
      row.textContent = `${item.booking_code} · ${item.customer_name} · ${item.plate_number || 'Unit belum dipilih'} · ${item.status} · Rp ${Number(item.estimated_total).toLocaleString('id-ID')}`;
      records.appendChild(row);
    });
  }

  async function connectVehicleManagement() {
    if (!pagePath.includes('/admin/fleet/units/')) return;
    const user = state.user || (await loadSession()).user;
    if (!user || !['admin', 'station_staff'].includes(user.role)) return;
    const section = addSection('Tambah Unit Armada');
    section.id = 'fleetpass-add-vehicle';
    const form = document.createElement('form');
    form.style.cssText = 'display:flex;gap:12px;flex-wrap:wrap;align-items:end;';
    const make = document.createElement('input');
    make.placeholder = 'Masukkan merek kendaraan';
    addField(form, 'Merek', make, true);
    const model = document.createElement('input');
    model.placeholder = 'Model kendaraan';
    addField(form, 'Model', model, true);
    const plate = document.createElement('input');
    plate.placeholder = 'Nomor polisi';
    addField(form, 'Plat nomor', plate, true);
    const category = document.createElement('select');
    category.add(new Option('Pilih kategori', ''));
    const categoryField = document.createElement('label');
    categoryField.style.cssText = 'display:grid;gap:6px;min-width:180px;font-size:14px;font-weight:600;';
    categoryField.append(document.createTextNode('Kategori'));
    category.style.cssText = 'padding:9px 10px;border:1px solid #aeb8ca;border-radius:6px;background:#fff;color:#17233b;';
    categoryField.appendChild(category);
    form.appendChild(categoryField);
    const capacity = document.createElement('input');
    capacity.type = 'number';
    capacity.min = '1';
    capacity.max = '99';
    capacity.placeholder = 'Jumlah kursi';
    addField(form, 'Kapasitas penumpang', capacity, true);
    const rate = document.createElement('input');
    rate.type = 'number';
    rate.min = '0';
    rate.placeholder = 'Tarif dalam rupiah';
    addField(form, 'Tarif per hari (Rp)', rate);
    const submit = document.createElement('button');
    submit.type = 'submit';
    submit.textContent = 'Simpan kendaraan';
    submit.style.cssText = 'padding:10px 14px;border:0;border-radius:6px;background:#1647a5;color:#fff;cursor:pointer;';
    form.appendChild(submit);
    section.appendChild(form);
    const vehiclesSection = addSection('Armada Terdaftar');
    try {
      const [{ categories }, { vehicles }] = await Promise.all([api('categories'), api('vehicles')]);
      categories.forEach((item) => category.add(new Option(item.name, item.id)));
      if (!vehicles.length) {
        addEmptyState(vehiclesSection, 'Belum ada data armada', 'Tambahkan unit pertama menggunakan formulir di atas.', 'Tambah unit armada', '#fleetpass-add-vehicle');
      }
      vehicles.forEach((item) => {
        const row = document.createElement('article');
        row.className = 'grid gap-1 border-t border-slate-100 py-4 sm:grid-cols-2';
        row.innerHTML = `<strong>${escapeHtml(item.make)} ${escapeHtml(item.model)} · ${escapeHtml(item.plate_number)}</strong><span>${escapeHtml(item.category || 'Kategori belum ditentukan')} · ${Number(item.passenger_capacity)} kursi</span><span>Status: ${escapeHtml(item.status)}</span><span>Tarif: Rp ${Number(item.daily_rate).toLocaleString('id-ID')} / hari</span>`;
        vehiclesSection.appendChild(row);
      });
    } catch (error) {
      showMessage(error.message, 'error');
    }
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      try {
        await api('vehicle_create', {
          make: make.value,
          model: model.value,
          plateNumber: plate.value,
          categoryId: category.value,
          capacity: capacity.value,
          dailyRate: rate.value,
        }, 'POST');
        showMessage('Kendaraan berhasil ditambahkan.');
        window.location.reload();
      } catch (error) {
        showMessage(error.message, 'error');
      }
    });
  }

  async function connectMaintenance() {
    if (!pagePath.includes('/admin/fleet/maintenance/')) return;
    const user = state.user || (await loadSession()).user;
    if (!user || !['admin', 'station_staff'].includes(user.role)) return;
    const [{ vehicles }, { maintenance }, { vendors }] = await Promise.all([
      api('vehicles'),
      api('maintenance'),
      api('maintenance_vendors'),
    ]);
    const section = addSection('Jadwalkan Servis');
    const form = document.createElement('form');
    form.style.cssText = 'display:flex;gap:12px;flex-wrap:wrap;align-items:end;margin-bottom:18px;';
    const vehicle = document.createElement('select');
    vehicle.add(new Option(vehicles.length ? 'Pilih unit' : 'Belum ada data armada', ''));
    vehicles.forEach((item) => vehicle.add(new Option(`${item.make} ${item.model} · ${item.plate_number}`, item.id)));
    addField(form, 'Kendaraan', vehicle, true);
    const job = document.createElement('input');
    job.placeholder = 'Servis berkala, rem, oli...';
    addField(form, 'Jenis pekerjaan', job, true);
    const date = document.createElement('input');
    date.type = 'date';
    addField(form, 'Tanggal mulai', date, true);
    const endDate = document.createElement('input');
    endDate.type = 'date';
    addField(form, 'Estimasi selesai', endDate);
    const vendor = document.createElement('select');
    vendor.add(new Option('Pilih bengkel (opsional)', ''));
    vendors.forEach((item) => vendor.add(new Option(item.name, item.id)));
    addField(form, 'Bengkel rekanan', vendor);
    const cost = document.createElement('input');
    cost.type = 'number';
    cost.min = '0';
    cost.placeholder = 'Estimasi biaya dalam rupiah';
    addField(form, 'Estimasi biaya (Rp)', cost);
    const description = document.createElement('input');
    description.placeholder = 'Catatan keluhan / pekerjaan';
    addField(form, 'Catatan', description);
    const checklistNames = [
      'Ganti oli mesin & filter',
      'Pemeriksaan rem dan ABS',
      'Detailing interior',
      'Pengecekan ban cadangan dan toolkit',
    ];
    const checklist = checklistNames.map((name) => {
      const label = document.createElement('label');
      label.style.cssText = 'display:flex;gap:6px;align-items:center;font-size:13px;';
      const checkbox = document.createElement('input');
      checkbox.type = 'checkbox';
      label.append(checkbox, document.createTextNode(name));
      form.appendChild(label);
      return { name, checkbox };
    });
    const submit = document.createElement('button');
    submit.type = 'submit';
    submit.textContent = 'Jadwalkan servis';
    submit.style.cssText = 'padding:10px 14px;border:0;border-radius:6px;background:#1647a5;color:#fff;cursor:pointer;';
    submit.disabled = vehicles.length === 0;
    if (submit.disabled) submit.className = 'cursor-not-allowed opacity-50';
    form.appendChild(submit);
    section.appendChild(form);
    const jobsSection = addSection('Riwayat Servis');
    if (!maintenance.length) {
      addEmptyState(
        jobsSection,
        'Belum ada data servis',
        'Jadwal dan riwayat servis akan tampil setelah dicatat.',
        vehicles.length ? undefined : 'Tambah unit armada',
        vehicles.length ? undefined : '/admin/fleet/units/'
      );
    }
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      try {
        await api('maintenance_create', {
          vehicleId: vehicle.value,
          jobType: job.value,
          startDate: date.value,
          estimatedEndDate: endDate.value,
          vendorId: vendor.value || null,
          estimatedCost: cost.value,
          description: description.value,
          checklist: checklist.map((item) => ({
            name: item.name,
            completed: item.checkbox.checked,
          })),
        }, 'POST');
        showMessage('Jadwal servis tersimpan.');
        window.location.reload();
      } catch (error) {
        showMessage(error.message, 'error');
      }
    });
    maintenance.forEach((item) => {
      const row = document.createElement('div');
      row.className = 'flex flex-wrap items-center gap-3 border-t border-slate-100 py-4';
      row.innerHTML = `<span>${escapeHtml(item.plate_number)} · ${escapeHtml(item.make)} ${escapeHtml(item.model)} · ${escapeHtml(item.job_type)} · ${escapeHtml(item.status)} · ${escapeHtml(item.start_date)}</span>`;
      if (item.status !== 'completed' && item.status !== 'cancelled') {
        addActionButton(row, 'Tandai selesai', 'complete-maintenance', item.id);
      }
      jobsSection.appendChild(row);
    });
  }

  async function connectHandover() {
    if (!pagePath.includes('/station/handover/')) return;
    const user = state.user || (await loadSession()).user;
    if (!user || !['admin', 'station_staff'].includes(user.role)) return;
    const { reservations } = await api('reservations');
    const { handovers } = await api('handovers');
    const section = addSection('Catat Serah Terima');
    const form = document.createElement('form');
    form.style.cssText = 'display:flex;gap:12px;flex-wrap:wrap;align-items:end;';
    const reservation = document.createElement('select');
    const eligibleReservations = reservations.filter((item) => ['confirmed', 'ongoing'].includes(item.status) && item.vehicle_id);
    reservation.add(new Option(eligibleReservations.length ? 'Pilih reservasi' : 'Belum ada reservasi aktif', ''));
    eligibleReservations
      .forEach((item) => reservation.add(new Option(`${item.booking_code} · ${item.customer_name} · ${item.plate_number}`, item.id)));
    addField(form, 'Reservasi', reservation, true);
    const type = document.createElement('select');
    type.add(new Option('Pilih tahap serah terima', ''));
    type.add(new Option('Check-out / pengambilan', 'check_out'));
    type.add(new Option('Check-in / pengembalian', 'check_in'));
    addField(form, 'Tahap serah terima', type, true);
    const odometer = document.createElement('input');
    odometer.type = 'number';
    odometer.min = '0';
    odometer.placeholder = 'Kilometer';
    addField(form, 'Odometer (KM)', odometer, true);
    const fuel = document.createElement('input');
    fuel.type = 'number';
    fuel.min = '0';
    fuel.max = '100';
    fuel.placeholder = 'Persentase';
    addField(form, 'BBM (%)', fuel);
    const note = document.createElement('input');
    note.placeholder = 'Catatan kondisi kendaraan';
    addField(form, 'Catatan', note);
    const checklist = ['STNK dan dokumen kendaraan', 'Kartu E-Toll', 'Ban cadangan dan perlengkapan', 'P3K dan perlengkapan keselamatan'];
    const checks = checklist.map((name) => {
      const label = document.createElement('label');
      label.style.cssText = 'display:flex;gap:6px;align-items:center;font-size:13px;';
      const input = document.createElement('input');
      input.type = 'checkbox';
      label.append(input, document.createTextNode(name));
      form.appendChild(label);
      return { name, input };
    });
    const submit = document.createElement('button');
    submit.type = 'submit';
    submit.textContent = 'Simpan serah terima';
    submit.style.cssText = 'padding:10px 14px;border:0;border-radius:6px;background:#1647a5;color:#fff;cursor:pointer;';
    submit.disabled = eligibleReservations.length === 0;
    if (submit.disabled) submit.className = 'cursor-not-allowed opacity-50';
    form.appendChild(submit);
    section.appendChild(form);
    if (!eligibleReservations.length) addEmptyState(section, 'Tidak ada reservasi siap serah terima', 'Reservasi berstatus terkonfirmasi akan tersedia untuk dicatat di sini.', 'Buka antrean reservasi', '/admin/approvals/');
    const historySection = addSection('Riwayat Serah Terima');
    if (!handovers.length) addEmptyState(historySection, 'Belum ada data serah terima', 'Aktivitas serah terima akan tampil setelah dicatat.');
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      try {
        await api('handover_create', {
          reservationId: reservation.value,
          eventType: type.value,
          odometerKm: odometer.value,
          fuelPercent: fuel.value,
          notes: note.value,
          checklist: checks.map((item) => ({ name: item.name, checked: item.input.checked })),
        }, 'POST');
        showMessage('Serah terima tersimpan.');
        window.location.reload();
      } catch (error) {
        showMessage(error.message, 'error');
      }
    });
    handovers.forEach((item) => {
      const row = document.createElement('div');
      row.className = 'border-t border-slate-100 py-3 text-sm text-slate-700';
      row.textContent = `${item.booking_code} · ${item.event_type} · ${item.plate_number} · KM ${Number(item.odometer_km).toLocaleString('id-ID')} · ${item.recorded_at}`;
      historySection.appendChild(row);
    });
  }

  async function handleDataAction(button) {
    const action = button.dataset.action;
    const id = Number(button.dataset.id);
    try {
      if (action === 'cancel-reservation') {
        if (!window.confirm('Batalkan reservasi ini?')) return;
        await api('reservation_cancel', { id }, 'POST');
      } else if (action === 'approve-reservation' || action === 'reject-reservation') {
        const decision = action === 'approve-reservation' ? 'approve' : 'reject';
        await api('approval_decide', { id, decision }, 'POST');
      } else if (action === 'approve-reschedule' || action === 'reject-reschedule') {
        const decision = action === 'approve-reschedule' ? 'approve' : 'reject';
        await api('reschedule_decide', { id, decision }, 'POST');
      } else if (action === 'confirm-payment') {
        await api('payment_confirm', { id }, 'POST');
      } else if (action === 'complete-maintenance') {
        await api('maintenance_complete', { id }, 'POST');
      } else if (action === 'create-payment') {
        const amount = window.prompt('Masukkan jumlah pembayaran (Rp):');
        if (!amount || !Number.isFinite(Number(amount)) || Number(amount) <= 0) return;
        await api('payment_create', {
          reservationId: id,
          amount: Number(amount),
          method: 'bank_transfer',
          paymentType: 'full',
        }, 'POST');
      } else {
        return;
      }
      showMessage('Perubahan berhasil disimpan ke database.');
      window.setTimeout(() => window.location.reload(), 500);
    } catch (error) {
      showMessage(error.message, 'error');
    }
  }

  function connectNavigation() {
    document.addEventListener('click', (event) => {
      const target = event.target instanceof Element ? event.target : null;
      if (!target) return;
      const actionButton = target.closest('[data-action]');
      if (actionButton) {
        event.preventDefault();
        event.stopPropagation();
        handleDataAction(actionButton);
        return;
      }

      const anchor = target.closest('a');
      if (anchor) {
        const label = anchor.textContent.toLowerCase();
        if (label.includes('keluar') || label.includes('logout')) {
          event.preventDefault();
          event.stopPropagation();
          api('logout', {}, 'POST')
            .catch((error) => showMessage(error.message, 'error'))
            .finally(() => window.location.assign(routeUrl('/auth/login/')));
          return;
        }
        if (anchor.getAttribute('href') === '#') {
          event.preventDefault();
          event.stopPropagation();
          const routes = [
            [/lupa|reset sandi/, '/auth/forgot-password/'],
            [/bantuan|help/, '/global-overlays/help-center/'],
            [/kendaraan|armada/, '/admin/fleet/units/'],
            [/jadwal|reservasi/, '/customer/booking/'],
            [/handover|inspeksi/, '/station/handover/'],
            [/approval|persetujuan/, '/admin/approvals/'],
            [/dashboard|overview/, '/admin/dashboard/'],
          ];
          const route = routes.find(([pattern]) => pattern.test(label));
          if (route) window.location.assign(routeUrl(route[1]));
          else showMessage('Halaman ini akan tersedia melalui menu FleetPass.');
          return;
        }
      }

      const button = target.closest('button');
      if (!button) return;
      const label = button.textContent.toLowerCase();
      if (label.includes('booking rental baru') || label.includes('pesan armada sekarang')) {
        window.location.assign(routeUrl('/customer/booking/new/'));
      } else if (label.includes('reservasi saya') || label.includes('lihat semua kontrak')) {
        window.location.assign(routeUrl('/customer/booking/'));
      } else if (label.includes('daftar akun') || label.includes('registrasi')) {
        window.location.assign(routeUrl('/auth/register/'));
      } else if (label.includes('lupa sandi') || label.includes('reset')) {
        window.location.assign(routeUrl('/auth/forgot-password/'));
      } else if (label.includes('akses cepat draft')) {
        window.location.assign(routeUrl('/customer/booking/'));
      }
    }, true);
  }

  async function start() {
    if (pagePath === routeUrl('/').toLowerCase()) return;
    connectNavigation();
    connectAppShell();
    connectRegistration();
    connectLogin();

    try {
      await loadSession();
      renderProfile(state.user);
    } catch (error) {
      showDatabaseNotice(`${error.message} Impor database.sql dan aktifkan MySQL untuk menggunakan penyimpanan data.`);
      return;
    }

    const task = [
      connectAppShellData(),
      connectFleetReadiness(),
      connectBookingForm(),
      connectReservationList(),
      connectApprovalList(),
      connectDashboard(),
      connectVehicleManagement(),
      connectMaintenance(),
      connectHandover(),
      connectReports(),
    ];
    const results = await Promise.allSettled(task);
    results.filter((result) => result.status === 'rejected')
      .forEach((result) => showMessage(result.reason?.message || 'Halaman gagal memuat data.', 'error'));
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start, { once: true });
  } else {
    start();
  }
})();
