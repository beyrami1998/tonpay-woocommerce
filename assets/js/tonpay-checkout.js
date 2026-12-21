(function () {
	'use strict';

	if (typeof tonpayData === 'undefined') {
		return;
	}

	var statusEl = document.getElementById('tonpay-status-msg');
	var verifyBtn = document.getElementById('tonpay-verify-btn');
	var isChecking = false;
	var pollTimer = null;

	document.querySelectorAll('.tonpay-copy-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var text = btn.getAttribute('data-copy');
			if (!text || !navigator.clipboard) {
				return;
			}
			navigator.clipboard.writeText(text).then(function () {
				var orig = btn.textContent;
				btn.textContent = tonpayData.i18n.copied;
				setTimeout(function () {
					btn.textContent = orig;
				}, 1500);
			});
		});
	});

	function checkPayment(manual) {
		if (isChecking) {
			return;
		}
		isChecking = true;
		if (manual && statusEl) {
			statusEl.textContent = tonpayData.i18n.checking;
		}

		var formData = new FormData();
		formData.append('action', 'tonpay_verify_payment');
		formData.append('nonce', tonpayData.nonce);
		formData.append('order_id', String(tonpayData.orderId));
		formData.append('order_key', tonpayData.orderKey);

		fetch(tonpayData.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: formData
		})
			.then(function (res) {
				return res.json();
			})
			.then(function (resp) {
				if (resp && resp.success && resp.data && resp.data.paid) {
					if (pollTimer) {
						clearInterval(pollTimer);
					}
					if (statusEl) {
						statusEl.textContent = tonpayData.i18n.confirmed;
						statusEl.style.color = '#16a34a';
						statusEl.style.fontWeight = '600';
					}
					setTimeout(function () {
						window.location.reload();
					}, 1200);
				} else if (manual && statusEl && resp && resp.data && resp.data.message) {
					statusEl.textContent = resp.data.message;
				}
			})
			.catch(function () {
				// Silent retry on next poll
			})
			.finally(function () {
				isChecking = false;
			});
	}

	if (verifyBtn) {
		verifyBtn.addEventListener('click', function () {
			checkPayment(true);
		});
	}

	pollTimer = setInterval(function () {
		checkPayment(false);
	}, 10000);
})();
