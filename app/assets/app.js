if ('serviceWorker' in navigator) {
  navigator.serviceWorker.register('sw.js');
}

// Umrechnung auf den Monat schon beim Ausfüllen; gespeichert wird, was der Server rechnet.
const price = document.querySelector('[name="price"]');
if (price) {
  const interval = document.querySelector('[name="billing_interval"]');
  const output = document.getElementById('umrechnung');
  const update = () => {
    let text = price.value.replace(/[\s€]/g, '');
    text = /^\d{1,3}(\.\d{3})+(,\d{1,2})?$/.test(text) ? text.replaceAll('.', '') : text;
    const amount = /^\d{1,6}([.,]\d{1,2})?$/.test(text) ? Number(text.replace(',', '.')) : 0;
    const perYear = (interval.value[0] === 'w' ? 52 : 12) / Number(interval.value.slice(1));
    const monthly = (amount * perYear / 12).toLocaleString('de-DE', { style: 'currency', currency: 'EUR' });
    output.textContent = amount > 0 && interval.value !== 'm1' ? `Das sind ${monthly} im Monat.` : '';
  };
  price.addEventListener('input', update);
  interval.addEventListener('change', update);
  update();
}
