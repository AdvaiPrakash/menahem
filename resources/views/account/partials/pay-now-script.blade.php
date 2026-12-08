<div id="account-pay-error" class="hidden mb-4 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold"></div>

<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
    window.retryOrderPayment = async function (orderNumber, buttonEl) {
        const errorBox = document.getElementById('account-pay-error');
        if (errorBox) {
            errorBox.classList.add('hidden');
            errorBox.textContent = '';
        }

        const originalText = buttonEl ? buttonEl.textContent : '';
        if (buttonEl) {
            buttonEl.disabled = true;
            buttonEl.textContent = 'Initializing...';
        }

        const showError = (msg) => {
            if (errorBox) {
                errorBox.textContent = msg;
                errorBox.classList.remove('hidden');
            }
            if (buttonEl) {
                buttonEl.disabled = false;
                buttonEl.textContent = originalText;
            }
        };

        try {
            const res = await fetch(`/account/orders/${encodeURIComponent(orderNumber)}/pay-now`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                }
            });
            const data = await res.json();

            if (!res.ok || !data.success) {
                if (data.already_paid && data.redirect_url) {
                    window.location.href = data.redirect_url;
                    return;
                }
                showError(data.message || 'Unable to initialize payment.');
                return;
            }

            const verifyHandler = async (response) => {
                try {
                    const verifyRes = await fetch('{{ route('checkout.verify-payment') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({
                            order_number: data.order_number,
                            razorpay_order_id: response.razorpay_order_id,
                            razorpay_payment_id: response.razorpay_payment_id,
                            razorpay_signature: response.razorpay_signature
                        })
                    });
                    const verifyData = await verifyRes.json();
                    if (verifyData.success && verifyData.redirect_url) {
                        window.location.href = verifyData.redirect_url;
                    } else {
                        showError(verifyData.message || 'Payment verification failed.');
                    }
                } catch (err) {
                    showError('Network error while verifying payment.');
                }
            };

            if (typeof Razorpay !== 'undefined' && data.razorpay_key_id && !data.is_simulated && !String(data.razorpay_order_id || '').startsWith('order_sim_')) {
                const rzp = new Razorpay({
                    key: data.razorpay_key_id,
                    amount: data.amount,
                    currency: data.currency,
                    name: data.business_name || 'Menahem Home & Living',
                    description: 'Order #' + data.order_number,
                    image: '{{ asset('/images/logo.png') }}',
                    order_id: data.razorpay_order_id,
                    prefill: {
                        name: data.customer_name,
                        email: data.customer_email,
                        contact: data.customer_phone
                    },
                    theme: { color: '#384230' },
                    handler: verifyHandler,
                    modal: {
                        ondismiss: () => showError('Payment was cancelled before completion. You can retry anytime.')
                    }
                });

                rzp.on('payment.failed', (failureResponse) => {
                    const description = failureResponse?.error?.description || 'Payment failed. Please retry.';
                    showError(description);
                    fetch('{{ route('checkout.payment-failed') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({
                            order_number: data.order_number,
                            razorpay_order_id: data.razorpay_order_id,
                            error_description: description
                        })
                    }).catch(() => {});
                });

                rzp.open();
            } else if (data.is_simulated) {
                await verifyHandler({
                    razorpay_order_id: data.razorpay_order_id,
                    razorpay_payment_id: 'pay_sim_' + Date.now(),
                    razorpay_signature: 'sim_sig_' + Date.now()
                });
            } else {
                showError('Payment gateway script is unavailable. Please refresh and try again.');
            }
        } catch (err) {
            showError('Something went wrong while connecting to the payment server.');
        }
    };
</script>
