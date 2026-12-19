/**
 * POS Payment Manager
 * Handles payment modal operations for POS system
 */

function posExtractSaleApiMessage(result) {
    if (!result || typeof result !== 'object') return '';
    if (result.message) return String(result.message);
    if (result.errors && typeof result.errors === 'object') {
        try {
            return Object.values(result.errors).flat().filter(Boolean).join(' ');
        } catch (e) {
            return '';
        }
    }
    return '';
}

class POSPaymentManager {
    constructor() {
        this.totalPayable = 0;
        this.selectedPayments = []; // Array of {payment_id, payment_name, account_type, amount}
        this.currentPaymentMethod = null; // Currently selected payment method for adding
        this.lastCustomerLoyaltyInfo = null;
        this.init();
        this.company_session_data = this.getCompanySessionData() || {};
        this.activeMultiCurrency = 'No';
        this.activeCurrencyRate = 1;
        this.activeCurrencyType = null;
        this._posMultiCurrenciesList = [];
        this.loadPosMultipleCurrenciesFromDom();
    }

    getCompanySessionData() {
        try {
            let company_data =  JSON.parse($('#company_data').val()) || {};
            company_data.default_employee_id = $('.default_employee_id').val() || null;
            return company_data;
        } catch (e) {
            console.error('Error parsing company info:', e);
            return {};
        }
    }

    loadPosMultipleCurrenciesFromDom() {
        this._posMultiCurrenciesList = [];
        const $src = $('#pos-payment-multiple-currencies-json');
        if (!$src.length) {
            return;
        }
        const raw = String($src.text() || '').trim();
        if (!raw) {
            return;
        }
        try {
            const parsed = JSON.parse(raw);
            if (Array.isArray(parsed)) {
                this._posMultiCurrenciesList = parsed.filter(c => c && c.currency && parseFloat(c.conversion_rate) > 0);
            }
        } catch (e) {
            console.warn('POS multiple currencies: invalid JSON', e);
            this._posMultiCurrenciesList = [];
        }
    }

    resetPaymentCurrencyToBase() {
        this.activeMultiCurrency = 'No';
        this.activeCurrencyRate = 1;
        this.activeCurrencyType = null;
        const $sel = $('#pos-payment-currency-select');
        if ($sel.length) {
            $sel.val('__base__');
        }
        this.refreshPaymentCurrencyUi();
    }

    /**
     * @param {boolean} showCurrencyRow - When true, reveal the currency row (e.g. user clicked "Change Currency").
     */
    populatePaymentCurrencySelect(showCurrencyRow = false) {
        this.loadPosMultipleCurrenciesFromDom();
        const $row = $('#pos-payment-currency-row');
        const $sel = $('#pos-payment-currency-select');
        if (!$row.length || !$sel.length) {
            return;
        }
        if (!this._posMultiCurrenciesList.length) {
            $row.hide();
            $sel.empty();
            this.resetPaymentCurrencyToBase();
            return;
        }
        const baseLabel = ($('#modal_pos_payment').attr('data-base-currency') || '').trim() || 'Base';
        $sel.empty();
        $sel.append($('<option>', { value: '__base__', text: baseLabel + ' (Default)' }));
        this._posMultiCurrenciesList.forEach((c) => {
            const rate = parseFloat(c.conversion_rate);
            if (!Number.isFinite(rate) || rate <= 0) {
                return;
            }
            const label = (c.currency || '') + ' (× ' + this.formatNumber(rate) + ')';
            $sel.append($('<option>', {
                value: String(c.id),
                text: label,
            }).attr('data-currency', c.currency).attr('data-rate', String(rate)));
        });
        $sel.val('__base__');
        this.resetPaymentCurrencyToBase();
        if (showCurrencyRow) {
            $row.show();
        } else {
            $row.hide();
        }
    }

    refreshPaymentCurrencyUi() {
        const $hint = $('#pos-payment-currency-hint');
        const baseLabel = ($('#modal_pos_payment').attr('data-base-currency') || '').trim() || '';
        if (this.activeMultiCurrency === 'Yes' && this.activeCurrencyType) {
            const rateTxt = this.activeCurrencyRate > 0 ? this.formatNumber(this.activeCurrencyRate) : '';
            $hint.text(rateTxt ? (`1 ${baseLabel || 'base'} = ${rateTxt} ${this.activeCurrencyType}`) : '');
            const cm = this.currentPaymentMethod;
            if (cm && cm.account_type === 'Cash') {
                $('#denomination-section').hide();
                $('.payment-details-section').css('grid-template-columns', '1fr');
            }
        } else {
            $hint.text('');
            const cm = this.currentPaymentMethod;
            if (cm && cm.account_type === 'Cash') {
                $('#denomination-section').show();
                $('.payment-details-section').css('grid-template-columns', '3fr 2fr');
            }
        }
    }

    paymentInputFromBase(baseAmt) {
        const b = this.parsePosAmount(baseAmt);
        if (this.activeMultiCurrency === 'Yes' && this.activeCurrencyRate > 0) {
            return this.roundMoney(b * this.activeCurrencyRate);
        }
        return b;
    }

    baseFromPaymentInput(inputAmt) {
        const x = this.parsePosAmount(inputAmt);
        if (this.activeMultiCurrency === 'Yes' && this.activeCurrencyRate > 0) {
            return this.roundMoney(x / this.activeCurrencyRate);
        }
        return x;
    }

    /**
     * Parse currency/amount text safely (strips commas, avoids NaN).
     */
    parsePosAmount(value) {
        if (value === null || value === undefined || value === '') {
            return 0;
        }
        const cleaned = String(value).replace(/,/g, '').trim();
        if (cleaned === '' || cleaned === '.') {
            return 0;
        }
        const n = parseFloat(cleaned);
        return Number.isFinite(n) ? n : 0;
    }

    /**
     * Normalize monetary values for arithmetic and API payloads.
     */
    roundMoney(value) {
        const n = Number(value) || 0;
        return parseFloat(n.toFixed(3));
    }

    paymentLineUsesMultiCurrency(accountType, gatewayData) {
        return !gatewayData && accountType !== 'Loyalty Point' && accountType !== 'Gateway' && this.activeMultiCurrency === 'Yes' && this.activeCurrencyRate > 0;
    }

    /**
     * Initialize payment manager
     */
    init() {
        this.setupEventListeners();
    }

    /**
     * Setup event listeners
     */
    setupEventListeners() {
        const self = this;

        // Default payment method button click handler
        function defaultPaymentMethodButtonClick() {
            // Seglo POS: a method picked from the POS quick buttons wins over the company default (one-shot)
            let preferredId = self.preferredPaymentId ? String(self.preferredPaymentId) : null;
            self.preferredPaymentId = null;
            if (preferredId && !$('.payment-method-btn').filter(function() {
                return String($(this).data('payment-id')) === preferredId;
            }).length) {
                preferredId = null;
            }
            $('.payment-method-btn').each(function() {
                const isTarget = preferredId
                    ? String($(this).data('payment-id')) === preferredId
                    : $(this).data('default') == 'Yes';
                if (isTarget) {
                    const paymentId = $(this).data('payment-id');
                    const paymentName = $(this).data('payment-name');
                    const accountType = $(this).data('account-type');
                    const gatewayName = $(this).data('gateway-name') || null;
                    
                    // Skip if it's the "Change Currency" button (no payment-id)
                    if (!paymentId) {
                        return;
                    }

                    if (accountType === 'Loyalty Point' && self.isWalkInCustomer()) {
                        return;
                    }
                    
                    // Set current payment method
                    self.currentPaymentMethod = {
                        id: paymentId,
                        name: paymentName,
                        account_type: accountType,
                        gateway_name: gatewayName
                    };
                    if (accountType === 'Loyalty Point' || gatewayName) {
                        self.resetPaymentCurrencyToBase();
                    }
                    
                    // Update button styles
                    $('.payment-method-btn').removeClass('btn-primary');
                    $('.payment-method-btn').addClass('btn-outline-primary');
                    $(this).addClass('btn-primary');
                    $(this).removeClass('btn-outline-primary');
                    
                    // Show denomination section if Cash and adjust grid layout
                    const $paymentDetailsSection = $('.payment-details-section');
                    if (accountType === 'Cash') {
                        $('#denomination-section').show();
                        self.resetDenomination();
                        $paymentDetailsSection.css('grid-template-columns', '3fr 2fr');
                        $('#gateway-payment-wrapper').hide();
                    } else {
                        $('#denomination-section').hide();
                        $('#gateway-payment-wrapper').hide();
                        $paymentDetailsSection.css('grid-template-columns', '1fr');
                    }
                    return false;
                } 
            });
            self.updatePaymentAmountFieldMode();
            self.refreshPaymentCurrencyUi();
        }
        
        $(document).on('click', '#pos-payment-btn', function(e) {
            // Will be called after modal is shown
        });

        // Payment method button click
        $(document).on('click', '.payment-method-btn', function(e) {
            e.preventDefault();
            const paymentId = $(this).data('payment-id');
            const paymentName = $(this).data('payment-name');
            const accountType = $(this).data('account-type');
            const gatewayName = $(this).data('gateway-name') || null;

            console.log(gatewayName);
            
            // Skip if it's the "Change Currency" button (no payment-id)
            if (!paymentId) {
                return;
            }

            if (accountType === 'Loyalty Point' && self.isWalkInCustomer()) {
                if (typeof showErrorNotification !== 'undefined') {
                    showErrorNotification('Loyalty points cannot be used for Walk-in Customer.');
                } else {
                    alert('Loyalty points cannot be used for Walk-in Customer.');
                }
                return;
            }
            
            // Check if payment method already exists
            if (self.isPaymentMethodAdded(paymentId)) {
                if (typeof showErrorNotification !== 'undefined') {
                    showErrorNotification(`${paymentName} is already added. Please remove it first to add again.`);
                } else {
                    alert(`${paymentName} is already added. Please remove it first to add again.`);
                }
                return;
            }

            // Remove active class from all payment method buttons
            $('.payment-method-btn').removeClass('btn-primary');
            $('.payment-method-btn').removeClass('btn-outline-primary');
            // Add active class to clicked button
            $(this).addClass('btn-primary');
            $(this).removeClass('btn-outline-primary');

            // Set current payment method
            self.currentPaymentMethod = {
                id: paymentId,
                name: paymentName,
                account_type: accountType,
                gateway_name: gatewayName
            };
            if (accountType === 'Loyalty Point' || gatewayName) {
                self.resetPaymentCurrencyToBase();
            }

            // Show denomination section if Cash and adjust grid layout
            const $paymentDetailsSection = $('.payment-details-section');
            if (accountType === 'Cash') {
                $('#denomination-section').show();
                self.resetDenomination();
                // Change grid to single column when Cash is selected
                $paymentDetailsSection.css('grid-template-columns', '3fr 2fr');
                $('#gateway-payment-wrapper').hide();
            } else {
                // Regular payment method (no gateway)
                $('#denomination-section').hide();
                $('#gateway-payment-wrapper').hide();
                // Restore original grid layout for non-Cash payments
                $paymentDetailsSection.css('grid-template-columns', '1fr');
            }

            self.updatePaymentAmountFieldMode();
            self.refreshPaymentCurrencyUi();

            // Focus on payment amount input (if not a gateway payment)
            if (!gatewayName) {
                $('#payment-amount-input').val('').focus();
            }
        });

        // Payment amount input - only update denomination total for Cash, don't auto-add
        $(document).on('input', '#payment-amount-input', function(e) {
            // Only update denomination total if Cash is selected
            if (self.currentPaymentMethod && self.currentPaymentMethod.account_type === 'Cash') {
                const amount = parseFloat($(this).val()) || 0;
                // Don't auto-add, just allow user to type
            }
        });

        // Payment amount input Enter key handler
        $(document).on('keypress', '#payment-amount-input', function(e) {
            if (e.which === 13 || e.keyCode === 13) { // Enter key
                e.preventDefault();
                self.handleAddPayment();
            }
        });

        // Cannot allocate more than remaining payable on this line — except for Cash,
        // where the customer may hand over more than the remaining (change is given back).
        $(document).on('blur', '#payment-amount-input', function() {
            const v = parseFloat(String($(this).val()).replace(/,/g, '')) || 0;
            const max = self.getRemainingPayable();
            const isCash = self.currentPaymentMethod && self.currentPaymentMethod.account_type === 'Cash';
            const isLoyalty = self.currentPaymentMethod && self.currentPaymentMethod.account_type === 'Loyalty Point';
            if (isLoyalty && !self.isWalkInCustomer()) {
                const info = self.lastCustomerLoyaltyInfo || {};
                const rate = parseFloat(info.loyalty_rate) || 0;
                const available = parseFloat(info.available_loyalty_points);
                if (!Number.isFinite(v) || v <= 0) {
                    return;
                }
                if (Number.isFinite(available) && v > available + 1e-6) {
                    self.showLoyaltyPointsCapToast(available);
                    $(this).val(self.formatPointsForDisplay(available));
                    return;
                }
                const maxPtsLine = self.getMaxLoyaltyPointsForLine();
                if (Number.isFinite(maxPtsLine) && v > maxPtsLine + 1e-6) {
                    $(this).val(self.formatPointsForDisplay(maxPtsLine));
                    return;
                }
                $(this).val(self.formatPointsForDisplay(v));
                return;
            }
            if (!isCash && max > 0) {
                const maxInput = self.paymentInputFromBase(max);
                if (v > maxInput + 0.0001) {
                    $(this).val(self.formatNumber(maxInput));
                }
            }
        });

        $(document).on('change', '#pos-payment-currency-select', function() {
            const v = $(this).val();
            if (v === '__base__') {
                self.resetPaymentCurrencyToBase();
            } else {
                const opt = $(this).find('option:selected');
                const cur = opt.attr('data-currency');
                const rate = parseFloat(opt.attr('data-rate'));
                if (cur && Number.isFinite(rate) && rate > 0) {
                    self.activeMultiCurrency = 'Yes';
                    self.activeCurrencyRate = rate;
                    self.activeCurrencyType = cur;
                } else {
                    self.resetPaymentCurrencyToBase();
                }
            }
            self.refreshPaymentCurrencyUi();
            self.updateRemainingAmount();
            const fill = self.getNextPaymentPrefillAmount();
            if (fill > 0 && self.currentPaymentMethod && !self.currentPaymentMethod.gateway_name) {
                const isLoyalty = self.currentPaymentMethod.account_type === 'Loyalty Point';
                $('#payment-amount-input').val(isLoyalty ? self.formatPointsForDisplay(fill) : self.formatNumber(fill));
                self.updateRemainingAmount(); // Seglo POS: enable Complete Payment for the prefilled amount
            }
        });

        // Denomination input change
        $(document).on('input', '.denomination-input', function(e) {
            self.calculateDenominationTotal();
            const total = self.getDenominationTotal();
            // Auto-fill payment amount input with denomination total for Cash payments.
            // For Cash we allow the raw denomination total (may exceed remaining → change on Add).
            if (total > 0 && self.currentPaymentMethod && self.currentPaymentMethod.account_type === 'Cash') {
                $('#payment-amount-input').val(self.formatNumber(total));
            }
        });

        // Seglo POS: re-check Complete Payment while the amount is typed
        $(document).on('input', '#payment-amount-input', function() {
            if (self.isWalkInCustomer()) {
                const remaining = self.roundMoney(self.totalPayable - self.getTotalPaid());
                const fullyPaid = Math.abs(remaining) < 0.0001;
                $('#pos-payment-submit-btn').prop('disabled', !fullyPaid && !self.hasPendingPaymentAmount());
            }
        });

        // Add payment button
        $(document).on('click', '#add-payment-btn', function(e) {
            e.preventDefault();
            self.handleAddPayment();
        });

        // Remove payment method
        $(document).on('click', '.remove-payment-btn', function(e) {
            e.preventDefault();
            const paymentId = parseInt($(this).data('payment-id'));
            self.removePaymentMethod(paymentId);
        });

        $(document).on('click', '.pos-change-currency-btn', function(e) {
            e.preventDefault();
            self.loadPosMultipleCurrenciesFromDom();
            if (!self._posMultiCurrenciesList.length) {
                if (typeof showErrorNotification !== 'undefined') {
                    showErrorNotification('No alternate currencies are configured. Add them under Multiple Currency in settings.');
                } else {
                    alert('No alternate currencies are configured. Add them under Multiple Currency in settings.');
                }
                return;
            }
            self.populatePaymentCurrencySelect(true);
            $('#pos-payment-currency-select').trigger('focus');
        });

        // Payment modal shown event
        $('#modal_pos_payment').on('shown.bs.modal', async function() {
            self.resetPaymentModal();
            self.populatePaymentCurrencySelect(false);
            // Refresh company session data and set Email, SMS, WhatsApp checkboxes from session defaults
            
            self.company_session_data = self.getCompanySessionData() || {};

            $('#email').prop('checked', self.company_session_data.smtp_default_selected_in_pos === 'Yes');
            $('#sms').prop('checked', self.company_session_data.sms_default_selected_in_pos === 'Yes');
            $('#whatsapp').prop('checked', self.company_session_data.whatsapp_default_selected_in_pos === 'Yes');
            // Set default payment method after modal is shown
            defaultPaymentMethodButtonClick();
            self.toggleLoyaltyPaymentButtons();
            // Pre-fill payment amount with remaining payable for fast sale completion
            const totalText = $('#pos-payment-total').text();
            const total = parseFloat(String(totalText).replace(/,/g, '')) || 0;
            if (total > 0) {
                self.totalPayable = self.roundMoney(total);
            }
            self.updateRemainingAmount();
            await self.refreshPaymentModalCustomerSummary();
            self.updatePaymentAmountFieldMode();
            const fill = self.getNextPaymentPrefillAmount();
            if (fill > 0) {
                const isLoyalty = self.currentPaymentMethod && self.currentPaymentMethod.account_type === 'Loyalty Point';
                $('#payment-amount-input').val(isLoyalty ? self.formatPointsForDisplay(fill) : self.formatNumber(fill));
                self.updateRemainingAmount(); // Seglo POS: enable Complete Payment for the prefilled amount
            }
        });

        $(document).on('change', '#customer-select', async function() {
            if ($('#modal_pos_payment').hasClass('show')) {
                if (self.isWalkInCustomer()) {
                    self.removeLoyaltyPaymentsFromSummary();
                }
                self.toggleLoyaltyPaymentButtons();
                await self.refreshPaymentModalCustomerSummary();
                self.updatePaymentAmountFieldMode();
                self.updateRemainingAmount();
            }
        });

        // Payment modal hidden event
        $('#modal_pos_payment').on('hidden.bs.modal', function() {
            self.resetPaymentModal();
        });

        // Submit payment
        $(document).on('click', '#pos-payment-submit-btn', function(e) {
            e.preventDefault();
            self.submitPayment(false);
        });

        // Due Sale button - create sale as due (not allowed for Walk-in Customer)
        $(document).on('click', '#pos-due-sale-btn', function(e) {
            e.preventDefault();
            const walkInCustomerId = $('#modal_pos_payment').data('walk-in-customer-id');
            const selectedCustomerId = $('#customer-select').val();
            if (walkInCustomerId && String(selectedCustomerId) === String(walkInCustomerId)) {
                if (typeof showErrorNotification !== 'undefined') {
                    showErrorNotification('Due sale is not allowed for Walk-in Customer. Please select a different customer.');
                } else {
                    alert('Due sale is not allowed for Walk-in Customer. Please select a different customer.');
                }
                return;
            }
            Swal.fire({
                title: 'Create Due Sale?',
                text: 'This sale will be recorded with full amount as due. No payment will be collected now.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Yes, create due sale',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    self.submitPayment(true);
                }
            });
        });
    }

    /**
     * Handle add payment (called from button click or Enter key)
     */
    async handleAddPayment() {
        let amount = this.parsePosAmount($('#payment-amount-input').val());
        
        if (!this.currentPaymentMethod) {
            if (typeof showErrorNotification !== 'undefined') {
                showErrorNotification('Please select a payment method first');
            } else {
                alert('Please select a payment method first');
            }
            return;
        }

        const maxRemaining = this.getRemainingPayable();
        if (maxRemaining <= 0) {
            if (typeof showErrorNotification !== 'undefined') {
                showErrorNotification('Total payable is already covered. Remove a payment line to change amounts.');
            } else {
                alert('Total payable is already covered. Remove a payment line to change amounts.');
            }
            return;
        }

        // Loyalty Point: payment input is POINTS redeemed; invoice line amount = points × loyalty_rate.
        if (this.currentPaymentMethod.account_type === 'Loyalty Point') {
            if (this.isWalkInCustomer()) {
                if (typeof showErrorNotification !== 'undefined') {
                    showErrorNotification('Loyalty points cannot be used for Walk-in Customer.');
                } else {
                    alert('Loyalty points cannot be used for Walk-in Customer.');
                }
                return;
            }

            await this.refreshPaymentModalCustomerSummary();
            const info = this.lastCustomerLoyaltyInfo || {};
            const rate = parseFloat(info.loyalty_rate) || 0;
            const minPts = parseFloat(info.minimum_point_to_redeem) || 0;
            const available = parseFloat(info.available_loyalty_points);

            if (!info.loyalty_enabled || !info.loyalty_applicable || rate <= 0) {
                if (typeof showErrorNotification !== 'undefined') {
                    showErrorNotification('Loyalty payment is not available for this sale.');
                } else {
                    alert('Loyalty payment is not available for this sale.');
                }
                return;
            }

            if (!Number.isFinite(available) || available + 1e-6 < minPts) {
                if (typeof showErrorNotification !== 'undefined') {
                    showErrorNotification(`You need at least ${minPts} loyalty points before you can redeem.`);
                } else {
                    alert(`You need at least ${minPts} loyalty points before you can redeem.`);
                }
                return;
            }

            const pointsRaw = parseFloat(String($('#payment-amount-input').val()).replace(/,/g, '')) || 0;

            if (pointsRaw <= 0) {
                if (typeof showErrorNotification !== 'undefined') {
                    showErrorNotification('Please enter a valid number of loyalty points.');
                } else {
                    alert('Please enter a valid number of loyalty points.');
                }
                return;
            }

            if (pointsRaw > available + 1e-6) {
                this.showLoyaltyPointsCapToast(available);
                $('#payment-amount-input').val(this.formatPointsForDisplay(available));
                return;
            }

            const maxPtsLine = this.getMaxLoyaltyPointsForLine();
            if (maxPtsLine <= 0) {
                if (typeof showErrorNotification !== 'undefined') {
                    showErrorNotification('Cannot redeem loyalty for this invoice (check remaining payable vs. points).');
                } else {
                    alert('Cannot redeem loyalty for this invoice (check remaining payable vs. points).');
                }
                return;
            }

            let finalPoints = Math.min(pointsRaw, maxPtsLine);
            finalPoints = parseFloat(parseFloat(finalPoints).toFixed(3));
            const finalAmt = parseFloat((finalPoints * rate).toFixed(4));

            if (finalPoints <= 0 || finalAmt <= 0) {
                if (typeof showErrorNotification !== 'undefined') {
                    showErrorNotification(`You cannot redeem more than ${this.formatPointsForDisplay(maxPtsLine)} points on this invoice.`);
                } else {
                    alert(`You cannot redeem more than ${this.formatPointsForDisplay(maxPtsLine)} points on this invoice.`);
                }
                return;
            }

            const usagePoint = finalPoints;

            const currentPaymentIdLp = this.currentPaymentMethod.id;
            this.addPaymentMethod(
                this.currentPaymentMethod.id,
                this.currentPaymentMethod.name,
                this.currentPaymentMethod.account_type,
                finalAmt,
                null,
                finalAmt,
                usagePoint
            );

            const nextRemLp = this.getRemainingPayable();
            this.currentPaymentMethod = null;
            $('.payment-method-btn').removeClass('btn-primary');
            $('.payment-method-btn').addClass('btn-outline-primary');
            this.selectNextPaymentMethod(currentPaymentIdLp);
            const prefLp = nextRemLp > 0 ? this.getNextPaymentPrefillAmount() : 0;
            if (prefLp > 0) {
                const loyaltyNext = !!(this.currentPaymentMethod && this.currentPaymentMethod.account_type === 'Loyalty Point');
                $('#payment-amount-input').val(loyaltyNext ? this.formatPointsForDisplay(prefLp) : this.formatNumber(prefLp));
            } else {
                $('#payment-amount-input').val('');
            }
            return;
        }

        // Regular payment methods (Cash, etc.)
        if (amount <= 0) {
            if (typeof showErrorNotification !== 'undefined') {
                showErrorNotification('Please enter a valid payment amount');
            } else {
                alert('Please enter a valid payment amount');
            }
            return;
        }

        // Store current payment method ID before adding
        const currentPaymentId = this.currentPaymentMethod.id;

        // If Cash payment, use denomination total if available
        let finalAmount = amount;
        if (this.currentPaymentMethod.account_type === 'Cash') {
            const denominationTotal = this.getDenominationTotal();
            if (denominationTotal > 0) {
                finalAmount = denominationTotal;
            }
        }

        // Remember the amount the customer actually handed over BEFORE we clamp it to the remaining payable.
        // For Cash: given can exceed remaining (customer gives 130 for a 125 bill → change 5 is due).
        // For non-Cash: given == paid (clamped).
        const rawGivenAmount = finalAmount;

        finalAmount = this.clampPaymentLineAmount(finalAmount);
        if (finalAmount <= 0) {
            if (typeof showErrorNotification !== 'undefined') {
                showErrorNotification(`Payment amount cannot exceed remaining payable (${this.formatMoney(maxRemaining)}).`);
            } else {
                alert(`Payment amount cannot exceed remaining payable (${this.formatMoney(maxRemaining)}).`);
            }
            return;
        }

        // For non-cash methods, if the user typed more than remaining, keep behaviour identical to before:
        // clamp the given amount too (no change is tracked for card/online payments).
        const isCash = this.currentPaymentMethod.account_type === 'Cash';
        const lineGivenAmount = isCash ? rawGivenAmount : finalAmount;

        if (!isCash && finalAmount < rawGivenAmount - 0.0001) {
            $('#payment-amount-input').val(this.formatNumber(finalAmount));
            if (typeof showInfoNotification !== 'undefined') {
                showInfoNotification(`Amount adjusted to remaining payable (${this.formatMoney(finalAmount)}).`);
            }
        }

        this.addPaymentMethod(
            this.currentPaymentMethod.id,
            this.currentPaymentMethod.name,
            this.currentPaymentMethod.account_type,
            finalAmount,
            null,
            lineGivenAmount
        );

        const nextRem = this.getRemainingPayable();
        this.currentPaymentMethod = null;
        // Remove active class from payment method buttons
        $('.payment-method-btn').removeClass('btn-primary');
        $('.payment-method-btn').addClass('btn-outline-primary');
        
        // Select next payment method (or current if only one)
        this.selectNextPaymentMethod(currentPaymentId);

        const pref = nextRem > 0 ? this.getNextPaymentPrefillAmount() : 0;
        if (pref > 0) {
            const loyaltyNext = !!(this.currentPaymentMethod && this.currentPaymentMethod.account_type === 'Loyalty Point');
            $('#payment-amount-input').val(loyaltyNext ? this.formatPointsForDisplay(pref) : this.formatNumber(pref));
        } else {
            $('#payment-amount-input').val('');
        }
    }

    /**
     * Check if payment method is already added
     */
    isPaymentMethodAdded(paymentId) {
        return this.selectedPayments.some(p => p.payment_id === paymentId);
    }

    /**
     * Add payment method
     *
     * @param {number|string} paymentId
     * @param {string}        paymentName
     * @param {string}        accountType
     * @param {number}        amount        Clamped amount actually applied to the invoice (<= remaining payable).
     * @param {object|null}   [gatewayData] Optional gateway info.
     * @param {number|null}   [givenAmount] Amount handed over by the customer. For cash, this may exceed
     *                                       the invoice's remaining payable; the excess becomes change.
     *                                       For non-cash methods, defaults to the clamped `amount`.
     * @param {number|null}   [usagePoint]   For Loyalty Point: decimal points deducted (optional; recomputed when omitted).
     */
    addPaymentMethod(paymentId, paymentName, accountType, amount, gatewayData = null, givenAmount = null, usagePoint = null) {
        // Check if already exists
        if (this.isPaymentMethodAdded(paymentId)) {
            if (typeof showErrorNotification !== 'undefined') {
                showErrorNotification(`${paymentName} is already added. Please remove it first to add again.`);
            } else {
                alert(`${paymentName} is already added. Please remove it first to add again.`);
            }
            return;
        }

        let lineAmount;
        if (accountType === 'Loyalty Point') {
            const remainingCap = this.getRemainingPayable();
            const loyaltyCap = this.getMaxLoyaltyPayAmount();
            const n = parseFloat(amount) || 0;
            lineAmount = Math.min(n, remainingCap, loyaltyCap);
            lineAmount = parseFloat(lineAmount.toFixed(4));
        } else {
            lineAmount = this.clampPaymentLineAmount(amount);
        }
        if (lineAmount <= 0) {
            if (typeof showErrorNotification !== 'undefined') {
                showErrorNotification(`Payment amount cannot exceed remaining payable (${this.formatMoney(this.getRemainingPayable())}).`);
            } else {
                alert(`Payment amount cannot exceed remaining payable (${this.formatMoney(this.getRemainingPayable())}).`);
            }
            return;
        }

        // Resolve the line's given_amount. Only Cash is allowed to exceed the clamped amount (change due).
        let lineGiven = (givenAmount !== null && givenAmount !== undefined && !isNaN(parseFloat(givenAmount)))
            ? parseFloat(givenAmount)
            : lineAmount;
        if (accountType !== 'Cash' && lineGiven > lineAmount) {
            lineGiven = lineAmount;
        }
        if (lineGiven < lineAmount) {
            // given can never be less than the amount applied to the invoice
            lineGiven = lineAmount;
        }

        // Add to selected payments
        const payment = {
            payment_id: paymentId,
            payment_name: paymentName,
            account_type: accountType,
            amount: this.roundMoney(lineAmount),
            given_amount: this.roundMoney(lineGiven)
        };

        if (accountType === 'Loyalty Point') {
            const rate = parseFloat(this.lastCustomerLoyaltyInfo?.loyalty_rate) || 0;
            let up = usagePoint !== null && usagePoint !== undefined && !isNaN(parseFloat(usagePoint))
                ? parseFloat(usagePoint)
                : (rate > 0 ? parseFloat((lineAmount / rate).toFixed(3)) : 0);
            if (!Number.isFinite(up)) {
                up = 0;
            }
            payment.usage_point = up;
        }
        // Add gateway data if provided
        if (gatewayData) {
            payment.gateway_transaction_id = gatewayData.gateway_transaction_id;
            payment.gateway_name = gatewayData.gateway_name;
        }

        const useMulti = this.paymentLineUsesMultiCurrency(accountType, gatewayData);
        const mcRate = useMulti ? (parseFloat(this.activeCurrencyRate) || 0) : 1;
        const mcType = useMulti ? this.activeCurrencyType : null;
        payment.multi_currency = useMulti && mcRate > 0 && mcType ? 'Yes' : 'No';
        payment.multi_currency_rate = payment.multi_currency === 'Yes' ? mcRate : 1;
        payment.currency_type = payment.multi_currency === 'Yes' ? mcType : null;

        this.selectedPayments.push(payment);

        // Update UI
        this.renderPaymentSummary();
        this.updateRemainingAmount();
        this.resetDenomination();
        $('#payment-amount-input').val('');
        this.currentPaymentMethod = null;
    }

    /**
     * Select next payment method after adding a payment
     */
    selectNextPaymentMethod(currentPaymentId) {
        const self = this;
        
        // Get all payment method buttons (excluding "Change Currency" button)
        const $paymentButtons = $('.payment-method-btn').filter(function() {
            return $(this).data('payment-id') !== undefined && !$(this).hasClass('d-none');
        });
        
        // Filter out already added payment methods
        const availablePayments = [];
        $paymentButtons.each(function() {
            const paymentId = $(this).data('payment-id');
            if (!self.isPaymentMethodAdded(paymentId)) {
                availablePayments.push(this);
            }
        });
        
        // If no available payments, select current one (if only one method exists)
        if (availablePayments.length === 0) {
            // Find current payment method button and select it
            $paymentButtons.each(function() {
                if ($(this).data('payment-id') == currentPaymentId) {
                    $(this).trigger('click');
                    return false; // break
                }
            });
            return;
        }
        
        // Find index of current payment in available payments
        let currentIndex = -1;
        $(availablePayments).each(function(index) {
            if ($(this).data('payment-id') == currentPaymentId) {
                currentIndex = index;
                return false; // break
            }
        });
        
        // Select next payment method (or first if current was last or not found)
        let nextIndex = currentIndex + 1;
        if (nextIndex >= availablePayments.length || currentIndex === -1) {
            nextIndex = 0; // Wrap around to first
        }
        
        const $nextButton = $(availablePayments[nextIndex]);
        if ($nextButton.length > 0) {
            $nextButton.trigger('click');
        }
    }

    /**
     * Remove payment method
     */
    removePaymentMethod(paymentId) {
        this.selectedPayments = this.selectedPayments.filter(p => p.payment_id !== paymentId);
        this.renderPaymentSummary();
        this.updateRemainingAmount();
    }

    /**
     * Render payment summary table
     */
    renderPaymentSummary() {
        const $tbody = $('#payment-summary-tbody');
        const $emptyRow = $('#payment-summary-empty');

        if (this.selectedPayments.length === 0) {
            $emptyRow.show();
            $tbody.find('tr:not(#payment-summary-empty)').remove();
            return;
        }

        $emptyRow.hide();
        $tbody.find('tr:not(#payment-summary-empty)').remove();

        this.selectedPayments.forEach(payment => {
            const baseForRow = payment.multi_currency === 'Yes' && parseFloat(payment.multi_currency_rate) > 0
                ? parseFloat(payment.amount) / parseFloat(payment.multi_currency_rate)
                : parseFloat(payment.amount);
            let amtHtml = this.formatMoney(baseForRow);
            if (payment.multi_currency === 'Yes' && payment.currency_type) {
                amtHtml += ` <small class="text-muted">(${this.formatMoney(payment.amount)} ${this.escapeHtml(payment.currency_type)})</small>`;
            }
            const row = $(`
                <tr>
                    <td class="w-50">${this.escapeHtml(payment.payment_name)}</td>
                    <td class="w-25 text-center">${amtHtml}</td>
                    <td class="w-25 text-end">
                        <button type="button" class="btn btn-sm text-danger remove-payment-btn" data-payment-id="${payment.payment_id}">
                            <i class="icon-base ti tabler-trash"></i>
                        </button>
                    </td>
                </tr>
            `);
            $tbody.append(row);
        });
    }

    /**
     * Calculate total paid amount (sum of amounts applied to the invoice).
     */
    getTotalPaid() {
        const total = this.selectedPayments.reduce((sum, payment) => {
            const a = this.parsePosAmount(payment.amount);
            if (payment.multi_currency === 'Yes') {
                const r = this.parsePosAmount(payment.multi_currency_rate);
                return sum + (r > 0 ? a / r : a);
            }
            return sum + a;
        }, 0);
        return this.roundMoney(total);
    }

    /**
     * Calculate total given amount (sum of what the customer handed over across all lines).
     * For cash overpayments this can exceed total paid.
     */
    getTotalGiven() {
        const total = this.selectedPayments.reduce((sum, payment) => {
            const amount = this.parsePosAmount(payment.amount);
            const hasGiven = payment.given_amount !== undefined && payment.given_amount !== null;
            const g = hasGiven ? this.parsePosAmount(payment.given_amount) : amount;
            if (payment.multi_currency === 'Yes') {
                const r = this.parsePosAmount(payment.multi_currency_rate);
                return sum + (r > 0 ? g / r : g);
            }
            return sum + g;
        }, 0);
        return this.roundMoney(total);
    }

    /**
     * Change amount = total given - total paid (never negative).
     */
    getChangeAmount() {
        const change = this.getTotalGiven() - this.getTotalPaid();
        return change > 0 ? this.roundMoney(change) : 0;
    }

    /**
     * Whether the selected customer is Walk-in (no due sales allowed).
     */
    isWalkInCustomer() {
        const walkInCustomerId = $('#modal_pos_payment').data('walk-in-customer-id');
        const selectedCustomerId = $('#customer-select').val();
        if (walkInCustomerId === undefined || walkInCustomerId === '' || walkInCustomerId === null) {
            return false;
        }
        return String(selectedCustomerId) === String(walkInCustomerId);
    }

    /**
     * Show Loyalty Point payment button only when the customer is not Walk-in (loyalty disabled for walk-in in UI).
     */
    toggleLoyaltyPaymentButtons() {
        const walkIn = this.isWalkInCustomer();
        $('.payment-method-btn').each(function () {
            const accountType = $(this).data('account-type');
            if (accountType === 'Loyalty Point') {
                $(this).toggleClass('d-none', walkIn);
            }
        });
    }

    /**
     * Remove loyalty payment lines when switching to Walk-in.
     */
    removeLoyaltyPaymentsFromSummary() {
        const loyaltyIds = [];
        this.selectedPayments.forEach((p) => {
            if (p.account_type === 'Loyalty Point') {
                loyaltyIds.push(parseInt(p.payment_id, 10));
            }
        });
        loyaltyIds.forEach((id) => this.removePaymentMethod(id));
        if (this.currentPaymentMethod && this.currentPaymentMethod.account_type === 'Loyalty Point') {
            this.currentPaymentMethod = null;
            $('.payment-method-btn').removeClass('btn-primary');
            $('.payment-method-btn').addClass('btn-outline-primary');
            $('#gateway-payment-wrapper').hide();
            $('#denomination-section').hide();
        }
    }

    /**
     * Loyalty redemption: payable amount ≤ min(remaining, available_points × loyalty_rate).
     */
    getMaxLoyaltyPayAmount() {
        const info = this.lastCustomerLoyaltyInfo || {};
        const remaining = this.getRemainingPayable();
        if (!info.loyalty_applicable || !info.loyalty_enabled || (parseFloat(info.loyalty_rate) || 0) <= 0) {
            return 0;
        }
        const available = parseFloat(info.available_loyalty_points);
        const rate = parseFloat(info.loyalty_rate);
        if (!Number.isFinite(available) || !Number.isFinite(rate) || rate <= 0) {
            return 0;
        }
        const minPts = parseFloat(info.minimum_point_to_redeem) || 0;
        if (available + 1e-6 < minPts) {
            return 0;
        }
        return Math.min(remaining, available * rate);
    }

    /**
     * Max loyalty points redeemable this line (by balance & remaining invoice × rate).
     */
    getMaxLoyaltyPointsForLine() {
        const info = this.lastCustomerLoyaltyInfo || {};
        const remaining = this.getRemainingPayable();
        const rate = parseFloat(info.loyalty_rate) || 0;
        const available = parseFloat(info.available_loyalty_points);
        const minPts = parseFloat(info.minimum_point_to_redeem) || 0;
        if (!info.loyalty_applicable || !info.loyalty_enabled || rate <= 0) {
            return 0;
        }
        if (!Number.isFinite(available) || available + 1e-6 < minPts) {
            return 0;
        }
        if (remaining <= 0) {
            return 0;
        }
        const maxByInvoice = remaining / rate;
        return Math.min(available, maxByInvoice);
    }

    /**
     * Default value for payment input: currency amount, or loyalty points when Loyalty Point is selected.
     */
    getNextPaymentPrefillAmount() {
        const rem = this.getRemainingPayable();
        if (this.currentPaymentMethod && this.currentPaymentMethod.account_type === 'Loyalty Point' && !this.isWalkInCustomer()) {
            const maxPts = this.getMaxLoyaltyPointsForLine();
            return maxPts > 0 ? maxPts : 0;
        }
        return rem > 0 ? this.paymentInputFromBase(rem) : 0;
    }

    /**
     * Format point value for loyalty input / display (trim unnecessary decimals).
     */
    formatPointsForDisplay(val) {
        const n = parseFloat(val);
        if (!Number.isFinite(n)) {
            return '';
        }
        if (Math.abs(n % 1) < 1e-9) {
            return String(Math.round(n));
        }
        return String(parseFloat(n.toFixed(3)));
    }

    /**
     * Toast when entered points exceed customer's available balance (e.g. 101 vs 100).
     */
    showLoyaltyPointsCapToast(availablePoints) {
        const availStr = this.formatPointsForDisplay(availablePoints);
        const tpl = $('#modal_pos_payment').attr('data-points-exceed-template');
        let msg;
        if (tpl && tpl.includes('%s')) {
            msg = tpl.replace('%s', availStr).replace('%s', availStr);
        } else {
            const nNum = parseFloat(availStr);
            const pl = Number.isFinite(nNum) && nNum === 1 ? '' : 's';
            msg = `You have ${availStr} point${pl}. You cannot enter more than ${availStr} point${pl}.`;
        }
        if (typeof showErrorNotification !== 'undefined') {
            showErrorNotification(msg);
        } else {
            alert(msg);
        }
    }

    /**
     * Switch Payment Amount field between currency and loyalty points labeling.
     */
    updatePaymentAmountFieldMode() {
        const $modal = $('#modal_pos_payment');
        const isLoyalty = !!(this.currentPaymentMethod && this.currentPaymentMethod.account_type === 'Loyalty Point');
        const $label = $('#pos-payment-amount-label');
        const $hintDef = $('#pos-payment-amount-hint-default');
        const $hintLoyalty = $('#pos-payment-amount-hint-loyalty');
        const $input = $('#payment-amount-input');
        if (!$label.length) {
            return;
        }

        const amtLabel = $modal.attr('data-text-payment-amount-label') || 'Payment Amount';
        const ptsLabel = $modal.attr('data-text-loyalty-points-label') || 'Loyalty points';
        const phAmt = $modal.attr('data-text-placeholder-amount') || 'Enter amount';
        const phPts = $modal.attr('data-text-placeholder-points') || 'Enter points';

        if (isLoyalty) {
            $label.text(ptsLabel);
            $hintDef.hide();
            $hintLoyalty.show();
            $input.attr('placeholder', phPts);
            $input.attr('data-entry-mode', 'loyalty-points');
        } else {
            $label.text(amtLabel);
            $hintDef.show();
            $hintLoyalty.hide();
            $input.attr('placeholder', phAmt);
            $input.removeAttr('data-entry-mode');
        }
    }

    /**
     * Amount still allowed to be allocated across payment lines (cannot exceed total payable).
     */
    getRemainingPayable() {
        const paid = this.getTotalPaid();
        const rem = this.roundMoney(this.totalPayable - paid);
        return rem > 0 ? rem : 0;
    }

    /**
     * Clamp a payment line amount so total paid never exceeds total payable.
     */
    clampPaymentLineAmount(amount) {
        const n = this.parsePosAmount(amount);
        const maxBase = this.getRemainingPayable();
        if (maxBase <= 0) {
            return 0;
        }
        const maxInput = this.paymentInputFromBase(maxBase);
        return this.roundMoney(Math.min(n, maxInput));
    }

    /**
     * Update remaining amount
     */
    updateRemainingAmount() {
        const totalPaid = this.getTotalPaid();
        const totalGiven = this.getTotalGiven();
        const changeAmount = this.getChangeAmount();
        const remaining = this.roundMoney(this.totalPayable - totalPaid);

        $('#payment-summary-total').text(this.formatMoney(totalPaid));
        $('#payment-remaining-amount').text(this.formatMoney(remaining));

        // Given / Change rows — only show when an overpayment occurred (change > 0).
        const $givenRow = $('#payment-summary-given-row');
        const $changeRow = $('#payment-summary-change-row');
        if (changeAmount > 0) {
            $('#payment-summary-given').text(this.formatMoney(totalGiven));
            $('#payment-summary-change').text(this.formatMoney(changeAmount));
            $givenRow.show();
            $changeRow.show();
        } else {
            $givenRow.hide();
            $changeRow.hide();
        }

        // Highlight if overpaid or underpaid
        const $remainingCell = $('#payment-remaining-amount');
        $remainingCell.removeClass('text-success text-danger text-warning');
        
        if (remaining < 0) {
            $remainingCell.addClass('text-danger');
        } else if (remaining === 0) {
            $remainingCell.addClass('text-success');
        } else {
            $remainingCell.addClass('text-warning');
        }

        // Walk-in: no due sale; must pay exactly total payable (cannot complete with remaining > 0)
        const walkIn = this.isWalkInCustomer();
        const $dueBtn = $('#pos-due-sale-btn');
        const $completeBtn = $('#pos-payment-submit-btn');
        if (walkIn) {
            $dueBtn.hide();
            const fullyPaid = Math.abs(remaining) < 0.0001;
            // Seglo POS: a typed-but-not-added amount counts; Complete Payment adds it automatically
            $completeBtn.prop('disabled', !fullyPaid && !this.hasPendingPaymentAmount());
        } else {
            $dueBtn.show();
            $completeBtn.prop('disabled', false);
        }

        // Hint max for next line
        const maxNext = this.getRemainingPayable();
        $('#payment-amount-input').attr('data-max-remaining', maxNext > 0 ? String(maxNext) : '0');
    }

    /**
     * Calculate denomination total
     */
    calculateDenominationTotal() {
        let total = 0;
        const self = this;
        $('.denomination-input').each(function() {
            const count = self.parsePosAmount($(this).val());
            const value = self.parsePosAmount($(this).data('value'));
            total += count * value;
        });
        $('#denomination-total').text(this.formatMoney(total));
        return this.roundMoney(total);
    }

    /**
     * Get denomination total
     */
    getDenominationTotal() {
        return this.calculateDenominationTotal();
    }

    /**
     * Reset denomination inputs
     */
    resetDenomination() {
        $('.denomination-input').val(0);
        $('#denomination-total').text('0.00');
    }

    /**
     * Open payment modal
     */
    openPaymentModal(totalPayable) {
        this.totalPayable = this.roundMoney(this.parsePosAmount(totalPayable));
        $('#pos-payment-total').text(this.formatMoney(this.totalPayable));
        this.resetPaymentModal();
        
        // Ensure denomination section is hidden initially
        $('.payment-details-section').css('grid-template-columns', '3fr 2fr');
        
        const modal = new bootstrap.Modal(document.getElementById('modal_pos_payment'));
        modal.show();
        
        // Note: Default payment method will be set in 'shown.bs.modal' event
    }

    /**
     * Show selected customer name, phone, and ledger balance (before this sale) above payment summary.
     */
    async refreshPaymentModalCustomerSummary() {
        const $name = $('#pos-payment-customer-name');
        const $phone = $('#pos-payment-customer-phone');
        const $prevDue = $('#pos-payment-customer-previous-due');
        const $loyaltyRow = $('#pos-payment-loyalty-row');
        const $loyaltyPts = $('#pos-payment-customer-loyalty-points');
        const $loyaltyHint = $('#pos-payment-loyalty-min-hint');
        if (!$name.length) {
            return;
        }

        const customerId = $('#customer-select').val();
        const walkInCustomerId = $('#modal_pos_payment').data('walk-in-customer-id');
        const $opt = $('#customer-select option:selected');

        if (!customerId) {
            $name.text('—');
            $phone.text('—');
            $prevDue.text(this.formatMoney(0));
            this.lastCustomerLoyaltyInfo = null;
            if ($loyaltyRow.length) {
                $loyaltyRow.hide();
            }
            return;
        }

        const displayName = ($opt.text() || '').trim() || '—';
        $name.text(displayName);

        if (walkInCustomerId !== undefined && walkInCustomerId !== '' && String(customerId) === String(walkInCustomerId)) {
            $phone.text('—');
            $prevDue.text(this.formatMoney(0));
            this.lastCustomerLoyaltyInfo = null;
            if ($loyaltyRow.length) {
                $loyaltyRow.hide();
            }
            return;
        }

        try {
            const baseUrl = $('#base_url').val() || window.location.origin;
            const response = await fetch(`${baseUrl}/pos/customer/${customerId}/credit-info`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            });
            const data = await response.json();
            if (data.status === 'success') {
                this.lastCustomerLoyaltyInfo = data;
                if (data.name) {
                    $name.text(data.name);
                }
                const ph = (data.phone || '').trim();
                $phone.text(ph !== '' ? ph : '—');
                const prev = parseFloat(data.previous_due);
                $prevDue.text(this.formatMoney(Number.isFinite(prev) ? prev : 0));

                if ($loyaltyRow.length && $loyaltyPts.length) {
                    if (data.loyalty_enabled && data.loyalty_applicable) {
                        const avail = parseFloat(data.available_loyalty_points);
                        const minPts = parseFloat(data.minimum_point_to_redeem) || 0;
                        const rate = parseFloat(data.loyalty_rate) || 0;
                        $loyaltyPts.text(Number.isFinite(avail) ? this.formatNumber(avail) : '0');
                        $loyaltyRow.show();
                        if ($loyaltyHint.length) {
                            const parts = [];
                            if (Number.isFinite(minPts) && minPts > 0) {
                                parts.push(`${minPts} pts min. to redeem`);
                            }
                            if (rate > 0 && Number.isFinite(avail)) {
                                parts.push(`max ${this.formatMoney(avail * rate)} from points`);
                            }
                            if (parts.length) {
                                $loyaltyHint.text(parts.join(' · '));
                                $loyaltyHint.show();
                            } else {
                                $loyaltyHint.hide();
                            }
                        }
                    } else {
                        $loyaltyRow.hide();
                    }
                }

                return;
            }
        } catch (e) {
            console.warn('Could not load customer summary for payment modal:', e);
        }

        this.lastCustomerLoyaltyInfo = null;
        $phone.text('—');
        $prevDue.text(this.formatMoney(0));
        if ($loyaltyRow.length) {
            $loyaltyRow.hide();
        }
    }

    /**
     * Check if customer can have additional due amount (credit limit validation).
     * @param {string|number} customerId - Customer ID
     * @param {number} dueAmount - Amount that would be added as due
     * @returns {Promise<{allowed: boolean, message?: string}>}
     */
    async checkCustomerCreditLimit(customerId, dueAmount) {
        try {
            const baseUrl = $('#base_url').val() || window.location.origin;
            const response = await fetch(`${baseUrl}/pos/customer/${customerId}/credit-info`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            });
            const data = await response.json();
            if (data.status !== 'success') {
                return { allowed: true }; // Allow if API fails (don't block sale)
            }
            const creditLimit = parseFloat(data.credit_limit) || 0;
            if (creditLimit <= 0) {
                return { allowed: true }; // No credit limit set
            }
            const availableCredit = parseFloat(data.available_credit) || 0;
            if (dueAmount <= availableCredit) {
                return { allowed: true };
            }
            const currentDue = parseFloat(data.current_due) || 0;
            return {
                allowed: false,
                message: `Customer credit limit exceeded. Credit limit: ${this.formatMoney(creditLimit)}, Current due: ${this.formatMoney(currentDue)}, Available credit: ${this.formatMoney(availableCredit)}. This sale would add ${this.formatMoney(dueAmount)} as due.`
            };
        } catch (e) {
            console.warn('Credit limit check failed:', e);
            return { allowed: true }; // Don't block on error
        }
    }

    /**
     * Reset payment modal
     */
    resetPaymentModal() {
        this.resetPaymentCurrencyToBase();
        this.selectedPayments = [];
        this.currentPaymentMethod = null;
        $('#payment-amount-input').val('');
        $('#pos-payment-currency-row').hide();
        this.resetDenomination();
        // Hide denomination section and reset grid layout
        $('.payment-details-section').css('grid-template-columns', '3fr 2fr');
        // Remove active class from payment method buttons
        $('.payment-method-btn').removeClass('active');
        this.renderPaymentSummary();
        this.updateRemainingAmount();
        this.updatePaymentAmountFieldMode();
    }

    /**
     * Submit payment
     * @param {boolean} isDueSale - If true, create sale as due (no payment collected). Walk-in Customer must be blocked by caller.
     */
    /**
     * Seglo POS: true when an amount is typed in the payment box for the selected method but not
     * added yet, and there is still something left to pay.
     */
    hasPendingPaymentAmount() {
        if (!this.currentPaymentMethod || !this.currentPaymentMethod.id) return false;
        if (this.isPaymentMethodAdded(this.currentPaymentMethod.id)) return false;
        const pending = this.parsePosAmount($('#payment-amount-input').val());
        return pending > 0 && this.getRemainingPayable() > 0;
    }

    async submitPayment(isDueSale = false) {
        // Seglo POS: "Complete Payment" without pressing "Add" first adds the typed amount
        if (!isDueSale && this.hasPendingPaymentAmount()) {
            const before = this.selectedPayments.length;
            await this.handleAddPayment();
            if (this.selectedPayments.length === before) {
                return; // add failed; handleAddPayment already showed why
            }
        }

        // Validation (skip payment requirement for due sale)
        if (!isDueSale && this.selectedPayments.length === 0) {
            if (typeof showErrorNotification !== 'undefined') {
                showErrorNotification('Please add at least one payment method');
            } else {
                alert('Please add at least one payment method');
            }
            return;
        }

        const freshTotal = this.parsePosAmount($('#pos-total-amount').text());
        if (freshTotal > 0) {
            this.totalPayable = this.roundMoney(freshTotal);
            $('#pos-payment-total').text(this.formatMoney(this.totalPayable));
        }

        const totalPaid = isDueSale ? 0 : this.getTotalPaid();
        const remaining = this.roundMoney(this.totalPayable - totalPaid);
        const dueAmount = isDueSale ? this.totalPayable : (remaining > 0 ? remaining : 0);

        // Walk-in: must pay full amount in this session (no due, no underpayment)
        if (!isDueSale && this.isWalkInCustomer()) {
            if (remaining > 0.0001) {
                if (typeof showErrorNotification !== 'undefined') {
                    showErrorNotification(`Walk-in customers must pay the full amount. Remaining: ${this.formatMoney(remaining)}.`);
                } else {
                    alert(`Walk-in customers must pay the full amount. Remaining: ${this.formatMoney(remaining)}.`);
                }
                return;
            }
            if (remaining < -0.0001) {
                if (typeof showErrorNotification !== 'undefined') {
                    showErrorNotification('Total paid cannot exceed total payable for Walk-in Customer.');
                } else {
                    alert('Total paid cannot exceed total payable for Walk-in Customer.');
                }
                return;
            }
        }

        // Credit limit check: if customer has credit limit and due amount would exceed it, block
        if (dueAmount > 0) {
            const customerId = $('#customer-select').val() || null;
            const customerIdNum = customerId ? parseInt(customerId, 10) : NaN;
            if (customerId && !isNaN(customerIdNum) && customerIdNum > 0) {
                const creditCheck = await this.checkCustomerCreditLimit(customerId, dueAmount);
                if (!creditCheck.allowed) {
                    if (typeof showErrorNotification !== 'undefined') {
                        showErrorNotification(creditCheck.message);
                    } else {
                        alert(creditCheck.message);
                    }
                    return;
                }
            }
        }

        // Warn if underpaid (but allow if user confirms) — not for due sale or Walk-in Customer
        if (!isDueSale && remaining > 0.0001 && !this.isWalkInCustomer()) {
            const confirmMsg = `Total paid (${this.formatMoney(totalPaid)}) is less than total payable (${this.formatMoney(this.totalPayable)}).
            Remaining: ${this.formatMoney(remaining)}.
            Do you want to proceed?`;
    
            const result = await Swal.fire({
                title: 'Are you sure?',
                text: confirmMsg,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Yes',
                cancelButtonText: 'No'
            });
    
            if (!result.isConfirmed) {
                return;
            }
        }

    


        // Get cart data from POSCartManager
        if (typeof posCartManager === 'undefined') {
            if (typeof showErrorNotification !== 'undefined') {
                showErrorNotification('Cart manager not found');
            } else {
                alert('Cart manager not found');
            }
            return;
        }

        if (posCartManager.cartItems.length === 0) {
            if (typeof showErrorNotification !== 'undefined') {
                showErrorNotification('Cart is empty. Please add items to cart.');
            } else {
                alert('Cart is empty. Please add items to cart.');
            }
            return;
        }

        const customerId = $('#customer-select').val() || null;
        const employeeId = $('#employee-select').val() || null;
        const subtotal = this.parsePosAmount($('#pos-subtotal').text());
        const tax = this.parsePosAmount($('#pos-tax').text());
        const shipping = posCartManager.cartSummaryShipping || this.parsePosAmount($('#pos-shipping-input').val());
        const discount = posCartManager.cartSummaryDiscount || 0;
        const discountType = posCartManager.cartSummaryDiscountType || 'fixed';
        const totalPayable = this.totalPayable;

        // Prepare cart items (include applicable_tax_id, tax_type for new GST backend calculation)
        const cartItems = posCartManager.cartItems.map(item => ({
            product_id: item.product_id,
            product_name: item.product_name,
            product_code: item.product_code,
            product_type: item.product_type,
            quantity: item.quantity,
            unit_price: item.unit_price,
            discount: item.discount || 0,
            discount_type: item.discount_type || 'fixed',
            tax_information: item.tax_information || [],
            applicable_tax_id: item.applicable_tax_id || null,
            tax_type: item.tax_type || 'Inclusive',
            selected_imei_serial: item.selected_imei_serial || [],
            selected_medicine_expiry: item.selected_medicine_expiry || [],
            item_seller_id: item.item_seller_id || null,
            combo_items: item.combo_items || [],
            is_promotion_free_item: item.is_promotion_free_item || false,
            promotion_id: item.promotion_id || (item.promotion && item.promotion.id) || null,
            promotion: item.promotion || null,
            has_promotion_discount: item.has_promotion_discount || false
        }));

        // Prepare payment data (empty for due sale)
        const payments = isDueSale ? [] : this.selectedPayments.map(payment => {
            const paymentData = {
                payment_id: payment.payment_id,
                payment_name: payment.payment_name,
                account_type: payment.account_type,
                amount: this.roundMoney(payment.amount),
                given_amount: this.roundMoney(
                    (payment.given_amount !== undefined && payment.given_amount !== null)
                        ? payment.given_amount
                        : payment.amount
                )
            };
            // Add gateway data if present
            if (payment.gateway_transaction_id) {
                paymentData.gateway_transaction_id = payment.gateway_transaction_id;
            }
            if (payment.gateway_name) {
                paymentData.gateway_name = payment.gateway_name;
            }
            if (payment.usage_point !== undefined && payment.usage_point !== null) {
                paymentData.usage_point = payment.usage_point;
            }
            paymentData.multi_currency = payment.multi_currency || 'No';
            paymentData.multi_currency_rate = payment.multi_currency === 'Yes'
                ? parseFloat(payment.multi_currency_rate) || 1
                : 1;
            paymentData.currency_type = payment.multi_currency === 'Yes' ? (payment.currency_type || null) : null;
            return paymentData;
        });

        const noteVal = ($('#pos-sale-note').val() || '').trim();
        const saleData = {
            customer_id: customerId ? parseInt(customerId) : null,
            employee_id: employeeId ? parseInt(employeeId) : null,
            cart_items: cartItems,
            subtotal: subtotal,
            tax: tax,
            discount: discount,
            discount_type: discountType,
            shipping: shipping,
            total_payable: this.roundMoney(totalPayable),
            payments: payments,
            total_paid: this.roundMoney(totalPaid),
            // given_amount = what the customer handed over across all lines (can exceed total_paid for cash change)
            given_amount: isDueSale ? 0 : this.roundMoney(this.getTotalGiven()),
            // change_amount = given - paid (cash overpayment change). Underpayment (remaining < 0 case) is still included for backward compatibility.
            change_amount: isDueSale
                ? 0
                : this.roundMoney(this.getChangeAmount() > 0 ? this.getChangeAmount() : (remaining < 0 ? Math.abs(remaining) : 0)),
            due_amount: this.roundMoney(isDueSale ? totalPayable : (remaining > 0 ? remaining : 0)),
            sale_as_due: isDueSale,
            send_email: $('#email').is(':checked'),
            send_sms: $('#sms').is(':checked'),
            send_whatsapp: $('#whatsapp').is(':checked'),
            sale_date: ($('#pos-sale-date').val() || '').trim() || new Date().toISOString().slice(0, 10),
            note: noteVal.length ? noteVal : null
        };

        // Check internet connection - but don't block if navigator.onLine is unreliable
        const internetConnected = window.internetConnected !== undefined ? window.internetConnected : navigator.onLine;
        
        // Only save offline if we're definitely offline AND the browser says so
        if (!internetConnected && !navigator.onLine) {
            // Save to IndexedDB for offline sync
            return await this.saveOfflineSale(saleData);
        }

        try {
            // Show loading
            if (typeof showInfoNotification !== 'undefined') {
                showInfoNotification('Processing payment...');
            }

            const baseUrl = $('#base_url').val() || window.location.origin;
            const isEditingSale = !!window.posEditingSaleId;
            const saveUrl = isEditingSale
                ? (baseUrl + route('sale.update', { sale: window.posEditingSaleId }, false, Ziggy))
                : `${baseUrl}/pos/sale`;
            const saveMethod = isEditingSale ? 'PUT' : 'POST';
            
            // Set a reasonable timeout (60 seconds) to handle ZATCA processing
            const controller = new AbortController();
            const timeoutId = setTimeout(() => controller.abort(), 60000); // 60 second timeout
            
            const response = await fetch(saveUrl, {
                method: saveMethod,
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: JSON.stringify(saleData),
                signal: controller.signal
            });
            
            clearTimeout(timeoutId);

            const result = await response.json();

            if (response.ok && result.status === 'success') {
                if (isEditingSale) {
                    window.posEditingSaleId = null;
                    // Remove edit_sale from URL so it shows only /pos
                    if (window.history && window.history.replaceState) {
                        window.history.replaceState({}, document.title, window.location.pathname);
                    }
                }
                if (typeof showSuccessNotification !== 'undefined') {
                    showSuccessNotification(isEditingSale ? 'Sale updated successfully! Sale No: ' + (result.sale_no || '') : `Sale completed successfully! Sale No: ${result.sale_no}`);
                } else {
                    alert(isEditingSale ? 'Sale updated successfully! Sale No: ' + (result.sale_no || '') : `Sale completed successfully! Sale No: ${result.sale_no}`);
                }

                // Open invoice popup window
                if (result.encrypted_id && typeof window.openInvoicePopup === 'function') {
                    window.openInvoicePopup(result.encrypted_id);
                }

                // Dismiss payment modal immediately so it is not stacked behind the invoice print window / heavy post-sale work.
                const paymentModal = bootstrap.Modal.getInstance(document.getElementById('modal_pos_payment'));
                if (paymentModal) {
                    paymentModal.hide();
                }

                // Update IndexedDB: remove IMEI/serial numbers and decrease stock (only for new sales, not edit)
                if (!isEditingSale && typeof posIndexedDB !== 'undefined' && cartItems.length > 0) {
                    try {
                        await posIndexedDB.updateProductsAfterSale(cartItems);
                        
                        const stockUiIds = typeof posIndexedDB.collectProductIdsForStockUiRefresh === 'function'
                            ? posIndexedDB.collectProductIdsForStockUiRefresh(cartItems)
                            : cartItems.map((x) => x.product_id);
                        for (const pid of stockUiIds) {
                            try {
                                const product = await posIndexedDB.getProductById(pid);
                                if (product && typeof posProductsDisplay !== 'undefined') {
                                    await posProductsDisplay.updateProductCardStock(pid, product.stock || 0);
                                }
                            } catch (error) {
                                console.error(`Error updating product card for product ${pid}:`, error);
                            }
                        }
                        
                        // Refresh product display to reflect updated stock
                        if (typeof posProductsDisplay !== 'undefined') {
                            // Trigger a refresh of the product grid
                            const currentCategoryId = posProductsDisplay.currentCategoryId;
                            const currentSearchTerm = posProductsDisplay.currentSearchTerm;
                            if (currentSearchTerm) {
                                await posProductsDisplay.handleSearch(currentSearchTerm);
                            } else if (currentCategoryId) {
                                await posProductsDisplay.handleCategoryClick(currentCategoryId, $(`.pos-category-item[data-category-id="${currentCategoryId}"], .pos-category-header[data-category-id="${currentCategoryId}"]`));
                            } else {
                                await posProductsDisplay.loadFirstChunk();
                            }
                        }
                    } catch (error) {
                        console.error('Error updating IndexedDB after sale:', error);
                        // Don't block the success flow if IndexedDB update fails
                    }
                }

                // Clear cart after successful save
                posCartManager.clearCart();
                $('#customer-select').val(this.company_session_data.default_customer).trigger('change');
                $('#employee-select').val(this.company_session_data.default_employee_id).trigger('change');
            } else {
                const errMsg = posExtractSaleApiMessage(result);
                if (result.error_code === 'subscription_invoice_limit') {
                    const msg = errMsg || 'Invoice limit reached.';
                    if (typeof showErrorNotification !== 'undefined') {
                        showErrorNotification(msg);
                    } else {
                        alert(msg);
                    }
                    return;
                }

                const retryable =
                    response.status >= 500 || response.status === 408 || response.status === 429;
                if (!isEditingSale && internetConnected && navigator.onLine && retryable) {
                    console.warn('Online save failed (retryable), attempting offline save:', errMsg || result.message);
                    return await this.saveOfflineSale(saleData);
                }

                // Show user-friendly error message
                let errorMessage = errMsg || 'Failed to process payment';
                
                // If error type is provided, show more specific message
                if (result.error_type === 'payment_gateway') {
                    errorMessage = result.message || 'Payment gateway error. Please check your payment method configuration.';
                } else if (result.error_type === 'database') {
                    errorMessage = result.message || 'Database error occurred. Please try again.';
                } else if (result.error_type === 'system') {
                    errorMessage = result.message || 'System error occurred. Please try again or contact support.';
                }
                
                if (typeof showErrorNotification !== 'undefined') {
                    showErrorNotification(errorMessage);
                } else {
                    alert(errorMessage);
                }
            }
        } catch (error) {
            console.error('Error processing payment:', error);
            
            // Only save offline if it's a genuine network error, not a timeout
            if (error.name === 'AbortError') {
                // Request timed out - might be ZATCA processing taking too long
                if (typeof showErrorNotification !== 'undefined') {
                    showErrorNotification('Payment processing is taking longer than expected. Please check if the sale was saved.');
                } else {
                    alert('Payment processing is taking longer than expected. Please check if the sale was saved.');
                }
                return; // Don't save to IndexedDB - sale might have been saved
            }
            
            // If network error (not timeout), save offline
            if (error.message && (error.message.includes('fetch') || error.message.includes('network') || error.message.includes('Failed to fetch'))) {
                // Only save offline if we're actually offline
                if (!navigator.onLine) {
                    return await this.saveOfflineSale(saleData);
                }
            }
            
            // Show user-friendly error message
            let errorMessage = 'An error occurred while processing the payment.';
            
            if (error.message) {
                // Hide technical details from user
                if (error.message.includes('fetch') || error.message.includes('network')) {
                    errorMessage = 'Network error. Please check your internet connection and try again.';
                } else if (error.message.includes('timeout')) {
                    errorMessage = 'Request timeout. Please try again.';
                } else {
                    errorMessage = 'An error occurred while processing the payment. Please try again or contact support.';
                }
            }
            
            if (typeof showErrorNotification !== 'undefined') {
                showErrorNotification(errorMessage);
            } else {
                alert(errorMessage);
            }
        }
    }

    /**
     * Save sale to IndexedDB for offline sync
     * @param {Object} saleData - Sale data
     */
    async saveOfflineSale(saleData) {
        try {
            // Prepare sale_detail and sale_payment structure
            const saleDetail = {
                customer_id: saleData.customer_id,
                employee_id: saleData.employee_id,
                cart_items: saleData.cart_items,
                subtotal: saleData.subtotal,
                tax: saleData.tax,
                discount: saleData.discount,
                discount_type: saleData.discount_type,
                shipping: saleData.shipping,
                total_payable: saleData.total_payable,
                sale_as_due: !!saleData.sale_as_due,
                sale_date: saleData.sale_date,
                note: saleData.note
            };

            const salePayment = {
                payments: saleData.payments || [],
                total_paid: saleData.total_paid || saleData.total_payable,
                change_amount: saleData.change_amount || 0,
                due_amount: saleData.due_amount || 0
            };

            const offlineSaleData = {
                sale_detail: saleDetail,
                sale_payment: salePayment
            };

            // Save to IndexedDB
            if (typeof posIndexedDB !== 'undefined') {
                const saleId = await posIndexedDB.saveOfflineSale(offlineSaleData);
                
                // Update IndexedDB: remove IMEI/serial numbers and decrease stock (for offline tracking)
                if (saleData.cart_items && saleData.cart_items.length > 0) {
                    try {
                        await posIndexedDB.updateProductsAfterSale(saleData.cart_items);
                    } catch (error) {
                        console.error('Error updating IndexedDB products after offline sale:', error);
                    }
                }

                if (typeof showSuccessNotification !== 'undefined') {
                    showSuccessNotification(`Sale saved offline! Will sync when internet is available. (ID: ${saleId})`);
                } else {
                    alert(`Sale saved offline! Will sync when internet is available. (ID: ${saleId})`);
                }

                // Generate and open offline invoice (no server needed)
                if (typeof POSOfflineInvoice !== 'undefined' && typeof POSOfflineInvoice.generateOfflineInvoice === 'function') {
                    const offlineRecord = { sale_detail: saleDetail, sale_payment: salePayment, created_at: new Date().toISOString(), synced: false };
                    POSOfflineInvoice.generateOfflineInvoice(offlineRecord, saleId, {
                        companySessionData: this.company_session_data,
                        customerName: $('#customer-select option:selected').text().trim(),
                        employeeName: $('#employee-select option:selected').text().trim(),
                        outletName: $('.outlet-name').text().trim()
                    });
                }

                // Close modal
                const modal = bootstrap.Modal.getInstance(document.getElementById('modal_pos_payment'));
                if (modal) {
                    modal.hide();
                }

                // Clear cart after offline save
                posCartManager.clearCart();
                $('#customer-select').val(this.company_session_data.default_customer).trigger('change');
                $('#employee-select').val(this.company_session_data.default_employee_id).trigger('change');
            } else {
                throw new Error('IndexedDB not available');
            }
        } catch (error) {
            console.error('Error saving offline sale:', error);
            if (typeof showErrorNotification !== 'undefined') {
                showErrorNotification('Failed to save sale offline: ' + error.message);
            } else {
                alert('Failed to save sale offline: ' + error.message);
            }
        }
    }

    /**
     * Format number - show decimals only if needed
     */
    /**
     * Seglo POS: display-only money format with thousands separators (e.g. 1,250,000.00).
     * Never use for <input> values: those are parsed back with parseFloat.
     */
    formatMoney(num) {
        const n = parseFloat(num);
        if (!Number.isFinite(n)) return '0.00';
        return n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    formatNumber(num) {
        if (num === null || num === undefined || isNaN(num)) {
            return '0.00';
        }
        const numValue = parseFloat(num);
        return numValue.toFixed(2);
    }

    /**
     * Escape HTML to prevent XSS
     */
    escapeHtml(text) {
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return String(text).replace(/[&<>"']/g, (m) => map[m]);
    }
}

// Initialize global instance
const posPaymentManager = new POSPaymentManager();

// Update POSCartManager to use payment modal
$(document).ready(function() {
    // Override openPaymentModal in POSCartManager if it exists
    if (typeof posCartManager !== 'undefined') {
        const originalOpenPaymentModal = posCartManager.openPaymentModal;
        posCartManager.openPaymentModal = function() {
            // Validation
            if (this.cartItems.length === 0) {
                if (typeof showErrorNotification !== 'undefined') {
                    showErrorNotification('Cart is empty. Please add items to cart.');
                } else {
                    alert('Cart is empty. Please add items to cart.');
                }
                return;
            }

            // Update total in payment modal
            const totalPayable = posPaymentManager.parsePosAmount($('#pos-total-amount').text());
            
            // Open payment modal using POSPaymentManager
            if (typeof posPaymentManager !== 'undefined') {
                posPaymentManager.openPaymentModal(totalPayable);
            }
        };
    }
});
