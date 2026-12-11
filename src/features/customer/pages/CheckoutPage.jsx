import UiIcon from '../../../components/common/AppIcons';
import { useEffect, useMemo, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import CustomerLayout from '../../../layouts/CustomerLayout';
import { useAuth } from '../../../hooks/useAuth';
import { useCart } from '../../../hooks/useCart';
import useAddresses from '../../../hooks/useAddresses';
import useContactNumbers, { MAX_SAVED_CONTACT_NUMBERS } from '../../../hooks/useContactNumbers';
import customerService from '../../../services/customerService';
import Button from '../../../components/common/Button';
import Badge from '../../../components/common/Badge';
import AddressFormModal from '../components/AddressFormModal';
import ItemizedPaymentSummary from '../components/ItemizedPaymentSummary';
import useDeliveryFeeQuotes from '../hooks/useDeliveryFeeQuotes';
import { formatFormalAddress } from '../../../utils/addressFormatter';
import ContactNumberFormModal from '../components/ContactNumberFormModal';
import DemoPaymentModal from '../../../components/payments/DemoPaymentModal';
import './CheckoutPage.css';
import {
  buildCheckoutPayload,
  DELIVERY_NOTES_MAX_LENGTH,
  expandRestaurantGroupsToSubOrders,
  findAddressBySelectionId,
  isValidPhilippineMobile,
  parseCheckoutValidationErrors,
  validateDeliveryContactPhone,
  validateDeliveryNotes,
  validateGroupDeliveryAddress,
} from '../utils/checkoutAddressValidation';

const PAYMENT_METHODS = [
  { id: 'cod', name: 'Cash on Delivery (COD)', desc: 'Pay with cash upon arrival of each delivery', icon: 'banknote', enabled: true },
  { id: 'gcash', name: 'GCash', desc: 'Pay instantly via GCash e-wallet', icon: 'smartphone', enabled: true },
  { id: 'maya', name: 'Maya', desc: 'Pay instantly via Maya e-wallet', icon: 'credit-card', enabled: true },
  { id: 'card', name: 'Credit or Debit Card', desc: 'Visa / Mastercard online card payment', icon: 'credit-card', enabled: true },
];

function createIdempotencyKey() {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID();
  }
  return `salo-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

export default function CheckoutPage() {
  const { user } = useAuth();
  const {
    restaurantGroups,
    itemsSubtotal,
    setRestaurantAddress,
    setItemAddress,
    clearCart,
  } = useCart();
  const { addresses, loading: addressesLoading, addAddress, updateAddress } = useAddresses();
  const {
    contactNumbers,
    defaultContactNumber,
    loading: contactsLoading,
    error: contactsError,
    addContactNumber,
  } = useContactNumbers();

  const [paymentMethod, setPaymentMethod] = useState('cod');
  const [orderNotes, setOrderNotes] = useState('');
  const [orderNotesBySubOrder, setOrderNotesBySubOrder] = useState({});
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [error, setError] = useState(null);
  const [priceReviewNotice, setPriceReviewNotice] = useState('');
  const [serverGroupTotals, setServerGroupTotals] = useState({});
  const [groupErrors, setGroupErrors] = useState({});
  const [itemErrorsByGroup, setItemErrorsByGroup] = useState({});
  const [hasItemCheckoutError, setHasItemCheckoutError] = useState(false);
  const [confirmedCheckout, setConfirmedCheckout] = useState(null);
  const [formModalOpen, setFormModalOpen] = useState(false);
  const [targetForNewAddress, setTargetForNewAddress] = useState(null);
  const [selectedContactId, setSelectedContactId] = useState(null);
  const [contactModalOpen, setContactModalOpen] = useState(false);
  const [promoInput, setPromoInput] = useState('');
  const [appliedPromo, setAppliedPromo] = useState(null);
  const [promoLoading, setPromoLoading] = useState(false);
  const [promoError, setPromoError] = useState('');
  const [availableDeliveryVouchers, setAvailableDeliveryVouchers] = useState([]);
  const [availableRestaurantVouchers, setAvailableRestaurantVouchers] = useState([]);
  const [selectedAdminPromoId, setSelectedAdminPromoId] = useState(null);
  const [selectedRestPromosBySubOrder, setSelectedRestPromosBySubOrder] = useState({});
  const [paymentActionLoading, setPaymentActionLoading] = useState(false);
  const [paymentActionError, setPaymentActionError] = useState('');
  const [demoPaymentOpen, setDemoPaymentOpen] = useState(false);
  const idempotencyKeyRef = useRef(createIdempotencyKey());

  const subOrders = useMemo(
    () => expandRestaurantGroupsToSubOrders(restaurantGroups),
    [restaurantGroups]
  );

  const {
    quotesByKey,
    enrichedSubOrders,
    allDeliveryQuotesReady,
    loading: quotesLoading,
    error: quotesError,
    retry: retryQuotes,
  } = useDeliveryFeeQuotes(subOrders, { enabled: !confirmedCheckout });

  useEffect(() => {
    if (confirmedCheckout || subOrders.length === 0) return;
    const uniqueRestIds = [...new Set(subOrders.map((s) => Number(s.restaurantId)).filter((id) => id > 0))];
    if (uniqueRestIds.length === 0) return;
    let active = true;
    customerService.getAvailableVouchers(uniqueRestIds)
      .then(({ deliveryVouchers, restaurantVouchers }) => {
        if (!active) return;
        setAvailableDeliveryVouchers(deliveryVouchers);
        setAvailableRestaurantVouchers(restaurantVouchers);
      })
      .catch(() => {});
    return () => {
      active = false;
    };
  }, [subOrders, confirmedCheckout]);

  const computedVouchersSummary = useMemo(() => {
    let totalDiscount = 0;
    const labels = [];

    enrichedSubOrders.forEach((sub) => {
      const restPromoId = selectedRestPromosBySubOrder[sub.subOrderKey];
      if (!restPromoId) return;
      const voucher = availableRestaurantVouchers.find((v) => v.promo_id === restPromoId);
      if (!voucher) return;
      const subSubtotal = Number(sub.subtotal || 0);
      if (subSubtotal < Number(voucher.minimum_order_amount || 0)) return;
      let disc = voucher.discount_type === 'percentage'
        ? subSubtotal * (Number(voucher.discount_value) / 100)
        : Number(voucher.discount_value);
      if (voucher.maximum_discount != null) {
        disc = Math.min(disc, Number(voucher.maximum_discount));
      }
      disc = Math.max(0, Math.min(disc, subSubtotal));
      totalDiscount += disc;
      labels.push(voucher.promo_name);
    });

    if (selectedAdminPromoId) {
      const adminVoucher = availableDeliveryVouchers.find((v) => v.promo_id === selectedAdminPromoId);
      const deliverySubs = enrichedSubOrders.filter((s) => s.fulfillment === 'delivery');
      const deliverySubtotal = deliverySubs.reduce((sum, s) => sum + Number(s.subtotal || 0), 0);
      const deliveryFees = deliverySubs.reduce((sum, s) => sum + Number(s.deliveryFee || 0), 0);
      if (adminVoucher && deliverySubs.length > 0 && deliverySubtotal >= Number(adminVoucher.minimum_order_amount || 0)) {
        let disc = adminVoucher.discount_type === 'percentage'
          ? deliveryFees * (Number(adminVoucher.discount_value) / 100)
          : Number(adminVoucher.discount_value);
        if (adminVoucher.maximum_discount != null) {
          disc = Math.min(disc, Number(adminVoucher.maximum_discount));
        }
        disc = Math.max(0, Math.min(disc, deliveryFees));
        totalDiscount += disc;
        labels.push(adminVoucher.promo_name);
      }
    }

    if (totalDiscount <= 0) return appliedPromo;
    return {
      promo_code: labels.join(' + '),
      discount_amount: Math.round(totalDiscount * 100) / 100,
    };
  }, [
    enrichedSubOrders,
    selectedRestPromosBySubOrder,
    selectedAdminPromoId,
    availableRestaurantVouchers,
    availableDeliveryVouchers,
    appliedPromo,
  ]);

  const applySubOrderAddress = (subOrder, nextAddress) => {
    if (subOrder.addressMode === 'multiple') {
      (subOrder.items || []).forEach((item) => {
        if (item.cartItemId) {
          setItemAddress(item.cartItemId, nextAddress);
        }
      });
      return;
    }
    setRestaurantAddress(subOrder.restaurantId, nextAddress);
  };

  const [editingLegacyAddress, setEditingLegacyAddress] = useState(null);

  const handleModalSaveAddress = async (newAddrPayload) => {
    const saved = editingLegacyAddress?.id
      ? await updateAddress(editingLegacyAddress.id, newAddrPayload)
      : await addAddress(newAddrPayload);
    if (targetForNewAddress && saved) {
      if (Array.isArray(targetForNewAddress.itemIds) && targetForNewAddress.itemIds.length > 0) {
        targetForNewAddress.itemIds.forEach((cartItemId) => setItemAddress(cartItemId, saved));
      } else if (targetForNewAddress.restaurantId) {
        setRestaurantAddress(targetForNewAddress.restaurantId, saved);
      }
      setGroupErrors({});
      setError(null);
    }
  };

  const groupValidations = useMemo(
    () => subOrders.map((subOrder) => validateGroupDeliveryAddress(subOrder, addresses, addressesLoading)),
    [subOrders, addresses, addressesLoading]
  );

  const hasInvalidDeliveryAddresses = groupValidations.some((v) => !v.isValid);
  const hasDeliverySubOrders = subOrders.some((subOrder) => subOrder.fulfillment === 'delivery');
  const selectedContact = useMemo(
    () =>
      contactNumbers.find((item) => item.id === selectedContactId) ||
      defaultContactNumber ||
      null,
    [contactNumbers, selectedContactId, defaultContactNumber]
  );
  const phoneValidation = useMemo(
    () => validateDeliveryContactPhone(user, subOrders),
    [user, subOrders]
  );
  const hasValidSelectedContact = Boolean(
    selectedContact && isValidPhilippineMobile(selectedContact.phoneNumber)
  );
  const hasInvalidPhoneForDelivery =
    hasDeliverySubOrders && !hasValidSelectedContact && !phoneValidation.isValid;
  const notesValidation = useMemo(
    () => validateDeliveryNotes({ orderNotes, orderNotesBySubOrder, subOrders }),
    [orderNotes, orderNotesBySubOrder, subOrders]
  );
  const hasInvalidDeliveryNotes = !notesValidation.isValid;

  const handleSaveNewContact = async (payload) => {
    const created = await addContactNumber(payload);
    if (created?.id) {
      setSelectedContactId(created.id);
    }
    setError(null);
  };

  const handleApplyPromo = async () => {
    const code = promoInput.trim().toUpperCase();
    if (!code) {
      setPromoError('Enter a promo code first.');
      return;
    }
    setPromoLoading(true);
    setPromoError('');
    try {
      const uniqueRestIds = [...new Set(subOrders.map((s) => s.restaurantId))];
      const singleRestId = uniqueRestIds.length === 1 ? uniqueRestIds[0] : null;
      const result = await customerService.validatePromoCode({
        promoCode: code,
        subtotal: displayedItemsSubtotal,
        restaurantId: singleRestId,
      });
      setAppliedPromo(result);
    } catch (err) {
      setAppliedPromo(null);
      setPromoError(err?.message || 'Promo code is invalid or cannot be applied.');
    } finally {
      setPromoLoading(false);
    }
  };

  const handleRemovePromo = () => {
    setAppliedPromo(null);
    setPromoInput('');
    setPromoError('');
  };

  const handleConfirmOnlinePayment = async () => {
    if (!confirmedCheckout?.payment?.payment_id) return;
    setPaymentActionLoading(true);
    setPaymentActionError('');
    try {
      const updated = await customerService.confirmPayment(confirmedCheckout.payment.payment_id);
      setConfirmedCheckout((prev) => (prev ? { ...prev, checkout_status: updated?.payment_status === 'paid' ? 'paid' : prev.checkout_status, payment: updated } : prev));
      setDemoPaymentOpen(false);
    } catch (err) {
      setPaymentActionError(err?.message || 'Unable to confirm payment.');
    } finally {
      setPaymentActionLoading(false);
    }
  };

  const handleFailOnlinePayment = async () => {
    if (!confirmedCheckout?.payment?.payment_id) return;
    setPaymentActionLoading(true);
    setPaymentActionError('');
    try {
      const updated = await customerService.failPayment(
        confirmedCheckout.payment.payment_id,
        'Simulated failed payment in offline demo mode.',
      );
      setConfirmedCheckout((prev) => (prev ? { ...prev, payment: updated } : prev));
      setDemoPaymentOpen(false);
    } catch (err) {
      setPaymentActionError(err?.message || 'Unable to update payment status.');
    } finally {
      setPaymentActionLoading(false);
    }
  };

  const handleRefreshPaymentStatus = async () => {
    if (!confirmedCheckout?.payment?.payment_id) return;
    setPaymentActionLoading(true);
    setPaymentActionError('');
    try {
      const updated = await customerService.getPayment(confirmedCheckout.payment.payment_id);
      setConfirmedCheckout((prev) => (
        prev
          ? {
            ...prev,
            checkout_status: updated?.payment_status === 'paid' ? 'paid' : prev.checkout_status,
            payment: updated,
          }
          : prev
      ));
    } catch (err) {
      setPaymentActionError(err?.message || 'Unable to refresh payment status.');
    } finally {
      setPaymentActionLoading(false);
    }
  };

  const handleRetryPaymentInitiation = async () => {
    if (!confirmedCheckout?.payment?.payment_id || paymentActionLoading) return;
    setPaymentActionLoading(true);
    setPaymentActionError('');
    try {
      const updated = await customerService.initiatePayment(confirmedCheckout.payment.payment_id);
      setConfirmedCheckout((prev) => (prev ? { ...prev, payment: updated } : prev));
    } catch (err) {
      setPaymentActionError(err?.message || 'Unable to generate payment link. Please try again.');
    } finally {
      setPaymentActionLoading(false);
    }
  };

  if (confirmedCheckout) {
    const paymentObj = confirmedCheckout.payment;
    const needsOnlineAction = paymentObj && paymentObj.payment_status === 'requires_customer_action';
    const isOnlinePaid = paymentObj && paymentObj.payment_status === 'paid';
    const isOnlineFailed = paymentObj && ['failed', 'expired', 'declined', 'cancelled', 'voided'].includes(paymentObj.payment_status);

    return (
      <CustomerLayout>
        <section style={{ maxWidth: 720, margin: '24px auto', padding: 'var(--space-6)', background: 'var(--surface-primary)', border: '1px solid var(--border-primary)', borderRadius: 'var(--radius-xl)' }}>
          <Badge variant={needsOnlineAction ? 'warning' : 'success'} size="md">
            {needsOnlineAction
              ? `Payment Pending (${String(confirmedCheckout.payment_method || '').toUpperCase()})`
              : isOnlinePaid
                ? `Order & Payment Confirmed (${String(confirmedCheckout.payment_method || '').toUpperCase()})`
                : 'Order Confirmed (COD)'}
          </Badge>
          <h1 style={{ fontSize: 'var(--font-size-2xl)', fontWeight: 700, margin: '12px 0 6px' }}>
            {needsOnlineAction
              ? 'Complete your online payment to finalize your order.'
              : 'Maraming salamat! Your order has been placed.'}
          </h1>
          <p style={{ color: 'var(--text-secondary)', fontSize: 'var(--font-size-sm)', marginBottom: 'var(--space-5)' }}>
            Total Confirmed Amount: <strong>₱{Number(confirmedCheckout.total_amount || 0).toFixed(2)}</strong> · Payment:{' '}
            {paymentObj
              ? `${String(paymentObj.payment_channel || confirmedCheckout.payment_method).toUpperCase()} (${paymentObj.payment_status})`
              : 'Cash on Delivery (Pending collection)'}
          </p>

          {needsOnlineAction && (
            <div style={{ padding: 'var(--space-4)', marginBottom: 'var(--space-5)', border: '1px solid var(--border-primary)', borderRadius: 'var(--radius-lg)', background: 'var(--surface-secondary)' }}>
              <div style={{ fontSize: 'var(--font-size-sm)', fontWeight: 600, marginBottom: 6 }}>
                Payment Reference: {paymentObj.payment_reference}
              </div>
              <p style={{ fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)', marginBottom: 'var(--space-3)' }}>
                Authorize your {String(paymentObj.payment_channel || '').toUpperCase()} payment of ₱{Number(paymentObj.amount || 0).toFixed(2)}.
              </p>
              {paymentActionError && (
                <p role="alert" style={{ color: 'var(--status-error-text)', fontSize: 'var(--font-size-xs)', marginBottom: 8 }}>
                  {paymentActionError}
                </p>
              )}
              <Button variant="primary" onClick={() => setDemoPaymentOpen(true)} disabled={paymentActionLoading}>
                {paymentActionLoading ? 'Processing...' : `Pay ₱${Number(paymentObj.amount || 0).toFixed(2)} Now`}
              </Button>
              <DemoPaymentModal
                open={demoPaymentOpen}
                onClose={() => setDemoPaymentOpen(false)}
                channel={paymentObj.payment_channel || confirmedCheckout.payment_method}
                amount={paymentObj.amount}
                reference={paymentObj.payment_reference}
                defaultAccount={user?.phone_number || ''}
                loading={paymentActionLoading}
                error={paymentActionError}
                onConfirm={handleConfirmOnlinePayment}
                onFail={handleFailOnlinePayment}
              />
            </div>
          )}

          {isOnlineFailed && (
            <div style={{ padding: 'var(--space-4)', marginBottom: 'var(--space-5)', border: '1px solid var(--status-error-border, #f5c2c7)', borderRadius: 'var(--radius-lg)', background: 'var(--surface-secondary)' }}>
              <p style={{ fontSize: 'var(--font-size-sm)', color: 'var(--status-error-text)', margin: 0 }}>
                Payment {paymentObj.payment_status}. Your order has not been confirmed for fulfillment.
              </p>
            </div>
          )}

          <div style={{ marginBottom: 'var(--space-5)' }}>
            <ItemizedPaymentSummary
              subOrders={confirmedCheckout.orders || []}
              title="Confirmed Payment Summary"
              grandTotalLabel="Total Confirmed"
            />
          </div>

          <div style={{ display: 'flex', flexDirection: 'column', gap: 'var(--space-3)', marginBottom: 'var(--space-6)' }}>
            {(confirmedCheckout.orders || []).map((ord) => (
              <div key={ord.order_id} style={{ padding: 'var(--space-4)', border: '1px solid var(--border-secondary)', borderRadius: 'var(--radius-lg)', background: 'var(--surface-secondary)' }}>
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 6 }}>
                  <strong>{ord.restaurant_name}</strong>
                  <Badge variant="warning" size="sm">{ord.order_status}</Badge>
                </div>
                <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)', marginBottom: 8 }}>
                  Ref: <strong>{ord.order_reference}</strong> · {ord.fulfillment === 'delivery' ? 'Delivery' : 'Pickup'}
                </div>
                <div style={{ fontSize: 'var(--font-size-xs)', display: 'flex', justifyContent: 'space-between' }}>
                  <span>Subtotal: ₱{Number(ord.subtotal_amount).toFixed(2)} · Fee: ₱{Number(ord.delivery_fee).toFixed(2)}</span>
                  <strong>Total: ₱{Number(ord.total_amount).toFixed(2)}</strong>
                </div>
                <div style={{ marginTop: 10 }}>
                  <Link to={`/customer/orders/${ord.order_id}`} style={{ fontSize: 'var(--font-size-xs)', fontWeight: 600, color: 'var(--accent)' }}>
                    View Order Details →
                  </Link>
                </div>
              </div>
            ))}
          </div>

          <div style={{ display: 'flex', gap: 'var(--space-3)', flexWrap: 'wrap' }}>
            <Link to="/customer/orders" style={{ textDecoration: 'none' }}>
              <Button variant="primary">View My Orders</Button>
            </Link>
            <Link to="/customer/restaurants" style={{ textDecoration: 'none' }}>
              <Button variant="outline">Browse More Restaurants</Button>
            </Link>
          </div>
        </section>
      </CustomerLayout>
    );
  }

  if (restaurantGroups.length === 0) {
    return (
      <CustomerLayout>
        <div style={{ textAlign: 'center', padding: 'var(--space-16) 0' }}>
          <p style={{ color: 'var(--text-secondary)' }}>You have no active items to checkout.</p>
          <Link to="/customer/restaurants" style={{ textDecoration: 'none', marginTop: 12, display: 'inline-block' }}>
            <Button variant="primary">Browse Restaurants</Button>
          </Link>
        </div>
      </CustomerLayout>
    );
  }

  const hasServerTotals = Object.keys(serverGroupTotals).length > 0;
  const displayedItemsSubtotal = hasServerTotals
    ? subOrders.reduce(
        (sum, subOrder) =>
          sum + (serverGroupTotals[subOrder.subOrderKey]?.subtotalAmount ?? Number(subOrder.subtotal || 0)),
        0
      )
    : itemsSubtotal;
  const displayedDeliveryFees = hasServerTotals
    ? subOrders.reduce(
        (sum, subOrder) =>
          sum + (serverGroupTotals[subOrder.subOrderKey]?.deliveryFee ?? Number(quotesByKey[subOrder.subOrderKey]?.deliveryFee ?? subOrder.deliveryFee ?? 0)),
        0
      )
    : enrichedSubOrders.reduce(
        (sum, subOrder) => sum + (subOrder.fulfillment === 'delivery' ? Number(subOrder.deliveryFee || 0) : 0),
        0
      );
  const displayedGrandTotal = displayedItemsSubtotal + displayedDeliveryFees;

  const handlePlaceOrder = async () => {
    if (isSubmitting || addressesLoading || quotesLoading) return;
    if (quotesError || (hasDeliverySubOrders && !allDeliveryQuotesReady)) {
      setError(quotesError || 'Please wait for delivery fee quotes to finish loading.');
      return;
    }
    if (hasInvalidDeliveryAddresses) {
      setError(
        addresses.length === 0
          ? 'Please add a saved delivery address before placing your order.'
          : 'Each delivery sub-order must have a valid saved delivery address before checkout can continue.'
      );
      return;
    }
    if (hasInvalidPhoneForDelivery) {
      setError(phoneValidation.error || 'A valid contact phone number is required for delivery orders.');
      return;
    }
    if (hasInvalidDeliveryNotes) {
      setError(notesValidation.error || `Delivery notes cannot exceed ${DELIVERY_NOTES_MAX_LENGTH} characters.`);
      return;
    }

    setIsSubmitting(true);
    setError(null);
    setPriceReviewNotice('');
    setGroupErrors({});
    setItemErrorsByGroup({});
    setHasItemCheckoutError(false);

    let submittedPayload = null;
    try {
      const expectedTotalsByRestaurant = Object.fromEntries(
        Object.entries(serverGroupTotals).map(([rid, info]) => [rid, info.totalAmount])
      );
      submittedPayload = buildCheckoutPayload({
        restaurantGroups,
        orderNotes,
        orderNotesBySubOrder,
        idempotencyKey: idempotencyKeyRef.current,
        expectedTotalsByRestaurant,
        deliveryFeeQuotesByKey: quotesByKey,
        contactNumberId: hasDeliverySubOrders && selectedContact?.id ? selectedContact.id : null,
        paymentMethod,
        promoCode: appliedPromo?.promo_code || '',
        adminPromoId: selectedAdminPromoId,
        restaurantPromoIdsBySubOrder: selectedRestPromosBySubOrder,
      });

      const checkout = await customerService.placeCheckoutOrder(submittedPayload);
      clearCart();
      setServerGroupTotals({});
      idempotencyKeyRef.current = createIdempotencyKey();
      setConfirmedCheckout(checkout);
      if (checkout?.payment?.payment_status === 'requires_customer_action') {
        setDemoPaymentOpen(true);
      }
    } catch (err) {
      if (err?.status === 409 && Array.isArray(err?.data?.data?.groups)) {
        const nextTotals = {};
        err.data.data.groups.forEach((g, gIdx) => {
          const key = subOrders[gIdx]?.subOrderKey || String(g.restaurant_id);
          nextTotals[key] = {
            subtotalAmount: Number(g.subtotal_amount),
            deliveryFee: Number(g.delivery_fee),
            totalAmount: Number(g.total_amount),
          };
        });
        setServerGroupTotals(nextTotals);
        setPriceReviewNotice('Prices changed, please review');
        setError(null);
        return;
      }

      const parsed = parseCheckoutValidationErrors(
        err?.errors,
        subOrders,
        submittedPayload?.groups || []
      );
      setGroupErrors(parsed.groupErrors);
      setItemErrorsByGroup(parsed.itemErrorsByGroup);
      setHasItemCheckoutError(parsed.hasItemErrors);
      setError(
        parsed.summaryMessage ||
          err?.message ||
          'Failed to submit order. Please review your cart and try again.'
      );
    } finally {
      setIsSubmitting(false);
    }
  };

  return (
    <CustomerLayout>
      <div style={{ marginBottom: 'var(--space-4)' }}>
        <Link to="/customer/cart" style={{ fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)', textDecoration: 'none', display: 'inline-flex', alignItems: 'center', gap: 4 }}>
          ← Return to Multi-Cart
        </Link>
      </div>

      {priceReviewNotice && (
        <div
          role="alert"
          style={{
            padding: 'var(--space-3) var(--space-4)',
            background: 'var(--status-warning-bg)',
            color: 'var(--status-warning-text)',
            border: '1px solid var(--status-warning-border, rgba(245, 158, 11, 0.4))',
            borderRadius: 'var(--radius-md)',
            fontSize: 'var(--font-size-sm)',
            fontWeight: 600,
            marginBottom: 'var(--space-5)',
          }}
        >
          {priceReviewNotice}
        </div>
      )}

      {error && (
        <div role="alert" style={{
          padding: 'var(--space-3) var(--space-4)',
          background: 'var(--status-error-bg)',
          color: 'var(--status-error-text)',
          borderRadius: 'var(--radius-md)',
          fontSize: 'var(--font-size-sm)',
          marginBottom: 'var(--space-5)',
          display: 'flex',
          justifyContent: 'space-between',
          alignItems: 'center',
          gap: 'var(--space-3)',
          flexWrap: 'wrap',
        }}>
          <span>{error}</span>
          {hasItemCheckoutError && (
            <Link
              to="/customer/cart"
              style={{
                fontSize: 'var(--font-size-xs)',
                fontWeight: 700,
                color: 'var(--status-error-text)',
                textDecoration: 'underline',
                whiteSpace: 'nowrap',
              }}
            >
              Review &amp; Update Items in Cart →
            </Link>
          )}
        </div>
      )}

      {hasInvalidDeliveryAddresses && (
        <div style={{
          padding: 'var(--space-3) var(--space-4)',
          background: 'var(--status-warning-bg)',
          color: 'var(--status-warning-text)',
          border: '1px solid var(--status-warning-border, rgba(245, 158, 11, 0.4))',
          borderRadius: 'var(--radius-md)',
          fontSize: 'var(--font-size-sm)',
          marginBottom: 'var(--space-5)',
        }}>
          {addresses.length === 0
            ? 'No saved delivery addresses found. Please add a delivery address to place your order.'
            : 'One or more delivery sub-orders need a valid selected address before you can place the order.'}
        </div>
      )}

      <div className="salo-checkout-page">
      <div className="salo-checkout-layout">
        {/* ── Left Column: Sub-Order Fulfillment Confirmations ── */}
        <div className="salo-checkout-main">
          <div>
            <h2 style={{ fontSize: 'var(--font-size-md)', fontWeight: 700, marginBottom: 'var(--space-3)' }}>
              1. Delivery & Fulfillment Allocations ({subOrders.length} Sub-Orders)
            </h2>

            <div style={{ display: 'flex', flexDirection: 'column', gap: 'var(--space-3)' }}>
              {subOrders.map((group, idx) => {
                const validation = groupValidations[idx] || { isValid: true, error: null };
                const selectedValue =
                  group.deliveryAddress?.id != null && findAddressBySelectionId(addresses, group.deliveryAddress.id)
                    ? String(group.deliveryAddress.id)
                    : '';
                const combinedGroupErrors = [
                  ...(validation.error ? [validation.error] : []),
                  ...((groupErrors[idx] || []).filter((msg) => msg !== validation.error)),
                ];
                const serverTotal = serverGroupTotals[group.subOrderKey];

                return (
                <div
                  key={group.subOrderKey}
                  style={{
                    background: 'var(--surface-primary)',
                    border: '1px solid var(--border-primary)',
                    borderRadius: 'var(--radius-lg)',
                    padding: 'var(--space-4)',
                    boxShadow: 'var(--shadow-xs)',
                  }}
                >
                  <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', marginBottom: 'var(--space-2)' }}>
                    <div>
                      <span style={{ fontSize: 10, fontWeight: 700, color: 'var(--text-muted)' }}>
                        SUB-ORDER {idx + 1}
                        {group.addressMode === 'multiple' && group.addressGroupCount > 1
                          ? ` · SPLIT DELIVERY ${group.addressGroupIndex + 1} OF ${group.addressGroupCount}`
                          : ''}
                      </span>
                      <h3 style={{ fontSize: 'var(--font-size-sm)', fontWeight: 700 }}>
                        {group.restaurantName}
                      </h3>
                    </div>
                    <Badge variant={group.fulfillment === 'delivery' ? 'primary' : 'info'} size="sm">
                      {group.fulfillment === 'delivery' ? <><UiIcon name="bike" size={14} /> Delivery</> : <><UiIcon name="shopping-bag" size={14} /> Pickup</>}
                    </Badge>
                  </div>

                  {group.fulfillment === 'delivery' ? (
                    <div style={{
                      marginTop: 'var(--space-3)',
                      padding: 'var(--space-3)',
                      background: 'var(--surface-secondary)',
                      borderRadius: 'var(--radius-md)',
                      border: '1px solid var(--border-secondary)',
                    }}>
                      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 'var(--space-2)', flexWrap: 'wrap', gap: 'var(--space-2)' }}>
                        <span style={{ fontSize: 10, fontWeight: 700, color: 'var(--text-muted)', textTransform: 'uppercase', letterSpacing: '0.06em' }}>
                          Delivery Destination
                        </span>
                        <select
                          value={selectedValue}
                          onChange={(e) => {
                            const val = e.target.value;
                            if (val === '__add_new__') {
                              setTargetForNewAddress({
                                restaurantId: group.restaurantId,
                                itemIds: group.addressMode === 'multiple' ? group.items.map((i) => i.cartItemId) : null,
                              });
                              setFormModalOpen(true);
                              return;
                            }
                            if (!val) {
                              applySubOrderAddress(group, null);
                              return;
                            }
                            const matched = findAddressBySelectionId(addresses, val);
                            if (matched) {
                              applySubOrderAddress(group, matched);
                              setGroupErrors((prev) => {
                                if (!prev[idx]) return prev;
                                const next = { ...prev };
                                delete next[idx];
                                return next;
                              });
                              setError(null);
                            }
                          }}
                          style={{
                            padding: '4px 8px',
                            borderRadius: 'var(--radius-sm)',
                            border: '1px solid var(--border-primary)',
                            background: 'var(--surface-primary)',
                            color: 'var(--text-primary)',
                            fontSize: 'var(--font-size-xs)',
                            fontWeight: 600,
                            cursor: 'pointer',
                            minHeight: 36,
                          }}
                          aria-label={`Change delivery address for ${group.restaurantName}`}
                        >
                          <option value="">-- Select delivery address --</option>
                          {addresses.map((addr) => (
                            <option key={addr.id} value={String(addr.id)}>
                              {addr.label}: {addr.street}, {addr.city}
                            </option>
                          ))}
                          <option value="__add_new__">+ Add new address...</option>
                        </select>
                      </div>

                      {group.deliveryAddress ? (
                        <div>
                          <div style={{ display: 'flex', alignItems: 'center', gap: 'var(--space-2)', marginBottom: 3, flexWrap: 'wrap' }}>
                            <strong style={{ fontSize: 'var(--font-size-sm)', color: 'var(--text-primary)' }}>
                              {group.deliveryAddress.label === 'Home' && <UiIcon name="home" size={14} style={{ marginRight: 4 }} />}
                              {group.deliveryAddress.label === 'Work' && <UiIcon name="briefcase" size={14} style={{ marginRight: 4 }} />}
                              {group.deliveryAddress.label === 'School' && <UiIcon name="graduation-cap" size={14} style={{ marginRight: 4 }} />}
                              {!['Home', 'Work', 'School'].includes(group.deliveryAddress.label) && <UiIcon name="map-pin" size={14} style={{ marginRight: 4 }} />}
                              {group.deliveryAddress.label}
                            </strong>
                            {group.deliveryAddress.isDefault && <Badge variant="success" size="sm">Default</Badge>}
                          </div>
                          <p style={{ margin: 0, fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)', lineHeight: 1.5 }}>
                            {formatFormalAddress(group.deliveryAddress)}
                          </p>
                          {(group.deliveryAddress.lat == null || group.deliveryAddress.lng == null) && (
                            <div role="status" style={{
                              marginTop: 6,
                              padding: '6px 10px',
                              borderRadius: 'var(--radius-sm)',
                              background: 'var(--status-warning-bg, #fff8e1)',
                              color: 'var(--status-warning-text, #7c5800)',
                              fontSize: 'var(--font-size-xs)',
                              display: 'flex',
                              alignItems: 'center',
                              justifyContent: 'space-between',
                              gap: 8,
                              flexWrap: 'wrap',
                            }}>
                              <span>Map pin not set on this saved address. Confirm pin for accurate routing.</span>
                              <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                onClick={() => {
                                  setEditingLegacyAddress(group.deliveryAddress);
                                  setTargetForNewAddress({
                                    restaurantId: group.restaurantId,
                                    itemIds: group.addressMode === 'multiple' ? group.items.map((i) => i.cartItemId) : null,
                                  });
                                  setFormModalOpen(true);
                                }}
                              >
                                Confirm map pin
                              </Button>
                            </div>
                          )}
                          {group.deliveryAddress.notes && (
                            <p style={{ margin: '4px 0 0', fontSize: 11, color: 'var(--text-muted)', fontStyle: 'italic' }}>
                              Rider Note: {group.deliveryAddress.notes}
                            </p>
                          )}
                        </div>
                      ) : (
                        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 'var(--space-2)', flexWrap: 'wrap' }}>
                          <p style={{ margin: 0, fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)' }}>
                            {addresses.length === 0
                              ? 'You have no saved delivery addresses yet.'
                              : 'Choose a saved delivery address from the dropdown above.'}
                          </p>
                          <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => {
                              setTargetForNewAddress({
                                restaurantId: group.restaurantId,
                                itemIds: group.addressMode === 'multiple' ? group.items.map((i) => i.cartItemId) : null,
                              });
                              setFormModalOpen(true);
                            }}
                          >
                            + Add Address
                          </Button>
                        </div>
                      )}
                    </div>
                  ) : (
                    <p style={{ fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)', margin: 'var(--space-2) 0 0' }}>
                      Fulfillment: <strong>Self-pickup at kitchen counter</strong>
                    </p>
                  )}

                  <div style={{ marginTop: 'var(--space-2)', display: 'flex', flexDirection: 'column', gap: 4, fontSize: 11, color: 'var(--text-muted)' }}>
                    {group.items.map((i, itemIdx) => {
                      const itemMsgs = itemErrorsByGroup[idx]?.[Number(i.id)];
                      const hasItemErr = Array.isArray(itemMsgs) && itemMsgs.length > 0;
                      const addOns = Array.isArray(i.selectedAddOns) ? i.selectedAddOns : [];
                      const addOnText = addOns
                        .map((a) => `${a.name}${Number(a.price || 0) > 0 ? ` (+₱${Number(a.price).toLocaleString()})` : ''}`)
                        .join(', ');
                      const lineTotal = Number.isFinite(Number(i.itemTotal))
                        ? Number(i.itemTotal)
                        : (Number(i.price || 0) + addOns.reduce((s, a) => s + Number(a.price || 0), 0)) * Number(i.quantity || 1);
                      return (
                        <div
                          key={i.cartItemId || `${i.id}-${itemIdx}`}
                          style={hasItemErr ? {
                            color: 'var(--status-error-text)',
                            background: 'var(--status-error-bg)',
                            padding: '4px 6px',
                            borderRadius: 'var(--radius-sm)',
                            fontWeight: 600,
                            display: 'flex',
                            justifyContent: 'space-between',
                            gap: 8,
                          } : {
                            display: 'flex',
                            justifyContent: 'space-between',
                            gap: 8,
                          }}
                        >
                          <span>
                            {i.quantity}x {i.name}
                            {addOnText ? ` (${addOnText})` : ''}
                            {hasItemErr ? ' (Unavailable)' : ''}
                          </span>
                          <span style={{ fontWeight: 600, whiteSpace: 'nowrap' }}>
                            ₱{lineTotal.toLocaleString()}
                          </span>
                        </div>
                      );
                    })}
                  </div>
                  <div style={{ marginTop: 'var(--space-3)' }}>
                    <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 4 }}>
                      <label
                        htmlFor={`suborder-notes-${group.subOrderKey}`}
                        style={{ fontSize: 11, fontWeight: 600, color: 'var(--text-secondary)' }}
                      >
                        Sub-Order Delivery Notes (optional)
                      </label>
                      <span
                        style={{
                          fontSize: 11,
                          color: (orderNotesBySubOrder[group.subOrderKey] || '').length > DELIVERY_NOTES_MAX_LENGTH
                            ? 'var(--status-error-text)'
                            : 'var(--text-muted)',
                        }}
                      >
                        {(orderNotesBySubOrder[group.subOrderKey] || '').length}/{DELIVERY_NOTES_MAX_LENGTH}
                      </span>
                    </div>
                    <textarea
                      id={`suborder-notes-${group.subOrderKey}`}
                      placeholder={group.deliveryAddress?.notes ? `Default address note: ${group.deliveryAddress.notes}` : 'Optional notes for this sub-order...'}
                      value={orderNotesBySubOrder[group.subOrderKey] || ''}
                      onChange={(e) => {
                        const val = e.target.value;
                        setOrderNotesBySubOrder((prev) => ({
                          ...prev,
                          [group.subOrderKey]: val,
                        }));
                      }}
                      maxLength={DELIVERY_NOTES_MAX_LENGTH}
                      rows={2}
                      className="textarea"
                      style={{ width: '100%', fontSize: 'var(--font-size-xs)' }}
                    />
                    {notesValidation.errors[group.subOrderKey] && (
                      <div role="alert" style={{ marginTop: 4, fontSize: 'var(--font-size-xs)', color: 'var(--status-error-text)' }}>
                        {notesValidation.errors[group.subOrderKey]}
                      </div>
                    )}
                  </div>
                  {serverTotal && (
                    <div style={{ marginTop: 'var(--space-2)', fontSize: 'var(--font-size-xs)', color: 'var(--text-primary)', fontWeight: 600 }}>
                      Updated Sub-Order Total: ₱{serverTotal.totalAmount.toLocaleString()}
                      {' '}(Subtotal ₱{serverTotal.subtotalAmount.toLocaleString()}
                      {group.fulfillment === 'delivery'
                        ? ` + Delivery ₱${serverTotal.deliveryFee.toLocaleString()}`
                        : ''})
                    </div>
                  )}
                  {combinedGroupErrors.length > 0 && (
                    <div role="alert" style={{ marginTop: 'var(--space-2)', padding: '8px 10px', borderRadius: 'var(--radius-sm)', background: 'var(--status-error-bg)', color: 'var(--status-error-text)', fontSize: 'var(--font-size-xs)' }}>
                      {combinedGroupErrors.map((msg, mIdx) => (
                        <div key={mIdx}>{msg}</div>
                      ))}
                      {itemErrorsByGroup[idx] && Object.keys(itemErrorsByGroup[idx]).length > 0 && (
                        <div style={{ marginTop: 6 }}>
                          <Link
                            to="/customer/cart"
                            style={{ fontWeight: 700, color: 'var(--status-error-text)', textDecoration: 'underline' }}
                          >
                            Return to Cart to review affected items →
                          </Link>
                        </div>
                      )}
                    </div>
                  )}
                </div>
                );
              })}
            </div>
          </div>

          {/* ── Contact Phone Number (Delivery Orders) ────────── */}
          {hasDeliverySubOrders && (
            <div style={{
              background: 'var(--surface-primary)',
              border: hasInvalidPhoneForDelivery ? '1px solid var(--status-error-text)' : '1px solid var(--border-primary)',
              borderRadius: 'var(--radius-lg)',
              padding: 'var(--space-4)',
              boxShadow: 'var(--shadow-xs)',
            }}>
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 'var(--space-3)', gap: 'var(--space-2)', flexWrap: 'wrap' }}>
                <div>
                  <h2 style={{ fontSize: 'var(--font-size-md)', fontWeight: 700, margin: 0 }}>
                    Contact Phone Number
                  </h2>
                  <p style={{ margin: '2px 0 0', fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)' }}>
                    Select which saved number riders should call upon delivery.
                  </p>
                </div>
                {contactNumbers.length < MAX_SAVED_CONTACT_NUMBERS && (
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => setContactModalOpen(true)}
                  >
                    + Add New Number
                  </Button>
                )}
              </div>

              {contactsError && (
                <div role="alert" style={{
                  marginBottom: 'var(--space-2)',
                  padding: 'var(--space-2) var(--space-3)',
                  borderRadius: 'var(--radius-sm)',
                  background: 'var(--status-error-bg)',
                  color: 'var(--status-error-text)',
                  fontSize: 'var(--font-size-xs)',
                }}>
                  {contactsError}
                </div>
              )}

              {contactsLoading && contactNumbers.length === 0 ? (
                <p style={{ margin: 0, fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)' }}>
                  Loading saved contact numbers...
                </p>
              ) : contactNumbers.length === 0 ? (
                <div style={{
                  padding: 'var(--space-3)',
                  borderRadius: 'var(--radius-md)',
                  border: '1px dashed var(--border-primary)',
                  background: 'var(--surface-secondary)',
                  display: 'flex',
                  justifyContent: 'space-between',
                  alignItems: 'center',
                  gap: 'var(--space-3)',
                  flexWrap: 'wrap',
                }}>
                  <p style={{ margin: 0, fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)' }}>
                    {phoneValidation.isValid
                      ? `Using account phone number: ${phoneValidation.phone}`
                      : 'No saved contact numbers yet. Add a Philippine mobile number for delivery updates.'}
                  </p>
                  <Button
                    type="button"
                    variant="primary"
                    size="sm"
                    onClick={() => setContactModalOpen(true)}
                  >
                    + Add Contact Number
                  </Button>
                </div>
              ) : (
                <div style={{ display: 'flex', flexDirection: 'column', gap: 'var(--space-2)' }}>
                  {contactNumbers.map((contact) => {
                    const isSelected = selectedContact?.id === contact.id;
                    return (
                      <label
                        key={contact.id}
                        style={{
                          display: 'flex',
                          alignItems: 'center',
                          gap: 'var(--space-3)',
                          padding: 'var(--space-3) var(--space-4)',
                          borderRadius: 'var(--radius-md)',
                          border: isSelected ? '1.5px solid var(--accent)' : '1px solid var(--border-primary)',
                          background: isSelected ? 'var(--accent-subtle)' : 'var(--surface-secondary)',
                          cursor: 'pointer',
                          transition: 'all var(--transition-fast)',
                        }}
                      >
                        <input
                          type="radio"
                          name="checkoutContactNumber"
                          value={contact.id}
                          checked={isSelected}
                          onChange={() => {
                            setSelectedContactId(contact.id);
                            setError(null);
                          }}
                        />
                        <div style={{ flex: 1, minWidth: 0 }}>
                          <div style={{ display: 'flex', alignItems: 'center', gap: 'var(--space-2)', flexWrap: 'wrap' }}>
                            <strong style={{ fontSize: 'var(--font-size-sm)', color: 'var(--text-primary)' }}>
                              {contact.label}
                            </strong>
                            {contact.isDefault && (
                              <Badge variant="success" size="sm">Default</Badge>
                            )}
                          </div>
                          <p style={{ margin: '2px 0 0', fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)', fontWeight: 600 }}>
                            <UiIcon name="smartphone" size={14} /> {contact.phoneNumber}
                          </p>
                        </div>
                      </label>
                    );
                  })}

                  {selectedContact && (
                    <div style={{
                      marginTop: 'var(--space-1)',
                      padding: 'var(--space-2) var(--space-3)',
                      borderRadius: 'var(--radius-sm)',
                      background: 'var(--surface-secondary)',
                      border: '1px solid var(--border-secondary)',
                      fontSize: 'var(--font-size-xs)',
                      color: 'var(--text-secondary)',
                    }}>
                      Selected for this order:{' '}
                      <strong style={{ color: 'var(--text-primary)' }}>
                        {selectedContact.label} · {selectedContact.phoneNumber}
                      </strong>
                    </div>
                  )}
                </div>
              )}
            </div>
          )}

          {/* ── Payment Method Selector ──────────────────────── */}
          <div>
            <h2 style={{ fontSize: 'var(--font-size-md)', fontWeight: 700, marginBottom: 'var(--space-3)' }}>
              2. Select Payment Method
            </h2>

            <div style={{ display: 'flex', flexDirection: 'column', gap: 'var(--space-2)' }}>
              {PAYMENT_METHODS.map((method) => {
                const isSelected = paymentMethod === method.id;
                return (
                  <label
                    key={method.id}
                    style={{
                      display: 'flex',
                      alignItems: 'center',
                      gap: 'var(--space-3)',
                      padding: 'var(--space-3) var(--space-4)',
                      borderRadius: 'var(--radius-md)',
                      border: isSelected ? '1.5px solid var(--accent)' : '1px solid var(--border-primary)',
                      background: isSelected ? 'var(--accent-subtle)' : 'var(--surface-primary)',
                      cursor: method.enabled ? 'pointer' : 'not-allowed',
                      opacity: method.enabled ? 1 : 0.6,
                      transition: 'all var(--transition-fast)',
                    }}
                  >
                    <input
                      type="radio"
                      name="paymentMethod"
                      value={method.id}
                      checked={isSelected}
                      disabled={!method.enabled}
                      onChange={() => method.enabled && setPaymentMethod(method.id)}
                    />
                    <span style={{ display: 'inline-flex', color: 'var(--accent)' }}><UiIcon name={method.icon} size={20} /></span>
                    <div style={{ flex: 1 }}>
                      <p style={{ fontSize: 'var(--font-size-sm)', fontWeight: 600, color: 'var(--text-primary)' }}>
                        {method.name}
                      </p>
                      <p style={{ fontSize: 11, color: 'var(--text-secondary)' }}>
                        {method.desc}
                      </p>
                    </div>
                  </label>
                );
              })}
            </div>
          </div>

          {/* Special Instructions */}
          <div>
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 'var(--space-2)' }}>
              <h2 style={{ fontSize: 'var(--font-size-md)', fontWeight: 700, margin: 0 }}>
                3. Delivery & Order Notes
              </h2>
              <span
                style={{
                  fontSize: 'var(--font-size-xs)',
                  color: orderNotes.length > DELIVERY_NOTES_MAX_LENGTH ? 'var(--status-error-text)' : 'var(--text-muted)',
                }}
              >
                {orderNotes.length}/{DELIVERY_NOTES_MAX_LENGTH}
              </span>
            </div>
            <textarea
              placeholder="e.g. Please call upon arrival at the gate, avoid ringing doorbell..."
              value={orderNotes}
              onChange={(e) => setOrderNotes(e.target.value)}
              maxLength={DELIVERY_NOTES_MAX_LENGTH}
              rows={2}
              className="textarea"
              style={{ width: '100%' }}
            />
            {notesValidation.errors.general && (
              <div role="alert" style={{ marginTop: 4, fontSize: 'var(--font-size-xs)', color: 'var(--status-error-text)' }}>
                {notesValidation.errors.general}
              </div>
            )}
          </div>
        </div>

        {/* ── Right Column: Final Financial Review ─────────── */}
        <div className="salo-checkout-summary-card">
          <div style={{ marginBottom: 'var(--space-6)' }}>
            <ItemizedPaymentSummary
              subOrders={enrichedSubOrders}
              serverGroupTotals={serverGroupTotals}
              appliedPromo={computedVouchersSummary}
              title="Payment Summary"
              grandTotalLabel="Estimated Total"
              note={quotesLoading
                ? 'Calculating distance-based delivery fees...'
                : 'Estimated total — final prices and delivery fees are confirmed by the server on checkout.'}
              promoSlot={(
                <div style={{ paddingTop: 'var(--space-2)', borderTop: '1px dashed var(--border-secondary)', display: 'flex', flexDirection: 'column', gap: 10 }}>
                  <div style={{ fontSize: 'var(--font-size-xs)', fontWeight: 700, color: 'var(--text-primary)' }}>
                    Available Vouchers
                  </div>

                  {availableDeliveryVouchers.length === 0 && availableRestaurantVouchers.length === 0 ? (
                    <p style={{ margin: 0, fontSize: 12, color: 'var(--text-muted)' }}>
                      No active vouchers available right now.
                    </p>
                  ) : (
                    <>
                      {hasDeliverySubOrders && availableDeliveryVouchers.length > 0 && (
                        <div style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
                          <span style={{ fontSize: 11, fontWeight: 600, color: 'var(--text-muted)' }}>SALO Delivery Vouchers</span>
                          {availableDeliveryVouchers.map((v) => {
                            const deliverySubtotal = enrichedSubOrders
                              .filter((s) => s.fulfillment === 'delivery')
                              .reduce((sum, s) => sum + Number(s.subtotal || 0), 0);
                            const minSpend = Number(v.minimum_order_amount || 0);
                            const eligible = deliverySubtotal >= minSpend;
                            const isSelected = selectedAdminPromoId === v.promo_id;
                            return (
                              <button
                                key={v.promo_id}
                                type="button"
                                disabled={!eligible}
                                onClick={() => setSelectedAdminPromoId(isSelected ? null : v.promo_id)}
                                style={{
                                  display: 'flex',
                                  justifyContent: 'space-between',
                                  alignItems: 'center',
                                  padding: '8px 10px',
                                  borderRadius: 8,
                                  border: isSelected ? '1.5px solid var(--accent, #f36b2b)' : '1px solid var(--border-primary)',
                                  background: isSelected ? 'rgba(243,107,43,0.08)' : 'var(--surface-primary)',
                                  opacity: eligible ? 1 : 0.55,
                                  cursor: eligible ? 'pointer' : 'not-allowed',
                                  textAlign: 'left',
                                  fontSize: 12,
                                }}
                              >
                                <span>
                                  <strong><UiIcon name="ticket" size={14} /> {v.promo_name}</strong>
                                  {!eligible && (
                                    <span style={{ display: 'block', fontSize: 11, color: 'var(--text-muted)' }}>
                                      Spend ₱{(minSpend - deliverySubtotal).toFixed(0)} more to use
                                    </span>
                                  )}
                                </span>
                                <span style={{ fontWeight: 600, color: 'var(--accent, #f36b2b)' }}>
                                  {isSelected ? 'Applied ✓' : 'Use'}
                                </span>
                              </button>
                            );
                          })}
                        </div>
                      )}

                      {enrichedSubOrders.map((sub) => {
                        const restVouchers = availableRestaurantVouchers.filter((v) => Number(v.restaurant_id) === Number(sub.restaurantId));
                        if (restVouchers.length === 0) return null;
                        return (
                          <div key={`vouchers-${sub.subOrderKey}`} style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
                            <span style={{ fontSize: 11, fontWeight: 600, color: 'var(--text-muted)' }}>{sub.restaurantName} Vouchers</span>
                            {restVouchers.map((v) => {
                              const subSubtotal = Number(sub.subtotal || 0);
                              const minSpend = Number(v.minimum_order_amount || 0);
                              const eligible = subSubtotal >= minSpend;
                              const isSelected = selectedRestPromosBySubOrder[sub.subOrderKey] === v.promo_id;
                              return (
                                <button
                                  key={v.promo_id}
                                  type="button"
                                  disabled={!eligible}
                                  onClick={() => setSelectedRestPromosBySubOrder((prev) => ({
                                    ...prev,
                                    [sub.subOrderKey]: isSelected ? null : v.promo_id,
                                  }))}
                                  style={{
                                    display: 'flex',
                                    justifyContent: 'space-between',
                                    alignItems: 'center',
                                    padding: '8px 10px',
                                    borderRadius: 8,
                                    border: isSelected ? '1.5px solid var(--accent, #f36b2b)' : '1px solid var(--border-primary)',
                                    background: isSelected ? 'rgba(243,107,43,0.08)' : 'var(--surface-primary)',
                                    opacity: eligible ? 1 : 0.55,
                                    cursor: eligible ? 'pointer' : 'not-allowed',
                                    textAlign: 'left',
                                    fontSize: 12,
                                  }}
                                >
                                  <span>
                                    <strong><UiIcon name="ticket" size={14} /> {v.promo_name}</strong>
                                    {!eligible && (
                                      <span style={{ display: 'block', fontSize: 11, color: 'var(--text-muted)' }}>
                                        Spend ₱{(minSpend - subSubtotal).toFixed(0)} more to use
                                      </span>
                                    )}
                                  </span>
                                  <span style={{ fontWeight: 600, color: 'var(--accent, #f36b2b)' }}>
                                    {isSelected ? 'Applied ✓' : 'Use'}
                                  </span>
                                </button>
                              );
                            })}
                          </div>
                        );
                      })}
                    </>
                  )}
                </div>
              )}
              footerSlot={hasDeliverySubOrders && selectedContact ? (
                <div style={{
                  display: 'flex',
                  justifyContent: 'space-between',
                  alignItems: 'center',
                  gap: 'var(--space-2)',
                  paddingTop: 'var(--space-2)',
                  borderTop: '1px solid var(--border-secondary)',
                  fontSize: 'var(--font-size-xs)',
                }}>
                  <span style={{ color: 'var(--text-secondary)' }}>Delivery Contact</span>
                  <span style={{ fontWeight: 600, color: 'var(--text-primary)' }}>
                    {selectedContact.label} · {selectedContact.phoneNumber}
                  </span>
                </div>
              ) : null}
            />
            {quotesError && (
              <div role="alert" style={{ marginTop: 10, padding: '8px 10px', borderRadius: 'var(--radius-md)', background: 'var(--status-error-bg)', color: 'var(--status-error-text)', fontSize: 'var(--font-size-xs)', display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8 }}>
                <span>{quotesError}</span>
                <Button type="button" variant="outline" size="sm" onClick={retryQuotes}>
                  Retry
                </Button>
              </div>
            )}
          </div>

          <Button
            variant="primary"
            size="lg"
            fullWidth
            loading={isSubmitting}
            disabled={hasInvalidDeliveryAddresses || hasInvalidPhoneForDelivery || hasInvalidDeliveryNotes || addressesLoading || quotesLoading || Boolean(quotesError) || (hasDeliverySubOrders && !allDeliveryQuotesReady) || isSubmitting}
            onClick={handlePlaceOrder}
            style={hasInvalidDeliveryAddresses || hasInvalidPhoneForDelivery || hasInvalidDeliveryNotes || addressesLoading || quotesLoading || Boolean(quotesError) || (hasDeliverySubOrders && !allDeliveryQuotesReady) ? { opacity: 0.6, cursor: 'not-allowed' } : undefined}
          >
            {addressesLoading
              ? 'Loading Delivery Addresses...'
              : quotesLoading
                ? 'Calculating Delivery Fees...'
                : quotesError
                  ? 'Delivery Fee Quote Failed'
                  : hasInvalidDeliveryAddresses
                    ? 'Complete Delivery Details'
                    : hasInvalidPhoneForDelivery
                      ? 'Add Contact Phone Number'
                      : hasInvalidDeliveryNotes
                        ? 'Shorten Delivery Notes'
                        : `Confirm & Place Order · ₱${displayedGrandTotal.toLocaleString()}`}
          </Button>

          <div style={{
            marginTop: 'var(--space-4)',
            padding: 'var(--space-3)',
            borderRadius: 'var(--radius-md)',
            background: 'var(--surface-secondary)',
            fontSize: 11,
            color: 'var(--text-muted)',
            lineHeight: 1.4,
            textAlign: 'center',
          }}>
            <UiIcon name="shield" size={14} /> Encrypted & trace-logged under authoritative SALO Business Rules.
          </div>
        </div>
      </div>
      </div>

      <AddressFormModal
        isOpen={formModalOpen}
        onClose={() => {
          setFormModalOpen(false);
          setTargetForNewAddress(null);
          setEditingLegacyAddress(null);
        }}
        onSave={handleModalSaveAddress}
        initialData={editingLegacyAddress}
        existingAddresses={addresses}
      />

      <ContactNumberFormModal
        isOpen={contactModalOpen}
        onClose={() => setContactModalOpen(false)}
        onSave={handleSaveNewContact}
        existingContacts={contactNumbers}
      />
    </CustomerLayout>
  );
}
