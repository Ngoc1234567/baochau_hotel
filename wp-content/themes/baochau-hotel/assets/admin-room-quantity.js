(() => {
  const forms = [...document.querySelectorAll('.bch-room-quantity')];
  let saving = false;
  const updateButtons = () => {
    forms.forEach(form => {
      const quantity = Number(form.querySelector('[data-quantity-value]').value);
      form.querySelectorAll('button[name="delta"]').forEach(button => {
        button.disabled = saving || form.dataset.uncertain === 'true' || (button.value === '-1' ? quantity <= 0 : quantity >= 10000);
      });
    });
  };
  forms.forEach(form => {
    form.addEventListener('submit', async event => {
      const delta = event.submitter?.value;
      if (!delta || !window.fetch) return;
      event.preventDefault();
      if (saving) return;
      const data = new FormData(form);
      data.set('action', 'bch_room_quantity');
      data.set('delta', delta);
      const message = form.querySelector('.bch-quantity-message');
      saving = true;
      updateButtons();
      form.setAttribute('aria-busy', 'true');
      message.classList.remove('is-error');
      message.textContent = 'Đang lưu…';
      let uncertain = true;
      try {
        const response = await fetch(form.dataset.ajaxUrl, {
          method: 'POST', body: data, credentials: 'same-origin'
        });
        const result = await response.json();
        if (!result.success) {
          if (result.data?.message) uncertain = false;
          throw new Error(result.data?.message || 'Không lưu được số phòng.');
        }
        const { id, quantity, total } = result.data;
        form.querySelector('[data-quantity-value]').value = quantity;
        const badge = form.closest('tr').querySelector('.bch-status');
        badge.className = `bch-status bch-status-${quantity > 0 ? 'confirmed' : 'pending'}`;
        badge.textContent = quantity > 0 ? 'Đang kinh doanh' : 'Tạm ngừng bán';
        document.querySelector('[data-room-total]').textContent = total;
        const editor = document.querySelector('.bch-editor form');
        if (editor?.querySelector('[name="id"]')?.value === String(id)) {
          editor.querySelector('[name="quantity"]').value = quantity;
        }
        uncertain = false;
        message.textContent = 'Đã lưu';
      } catch (error) {
        message.classList.add('is-error');
        message.textContent = uncertain
          ? 'Chưa xác định được kết quả lưu. Vui lòng tải lại trang để kiểm tra trước khi bấm tiếp.'
          : error.message;
      } finally {
        saving = false;
        form.removeAttribute('aria-busy');
        if (uncertain) form.dataset.uncertain = 'true';
        updateButtons();
      }
    });
  });
})();
