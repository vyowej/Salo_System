import { createContext, useState, useEffect, useMemo, useCallback } from 'react';
import apiClient from '../services/apiClient';
import customerService from '../services/customerService';
import addressService, { ADDRESSES_CHANGED_EVENT } from '../services/addressService';
import { findAddressBySelectionId } from '../features/customer/utils/checkoutAddressValidation';
import { useAuth } from '../hooks/useAuth';
import {
  createEmptyCartStorage,
  readCartStorage,
  writeCartStorage,
} from '../utils/cartStorage';

const CartContext = createContext(null);
let deliveryFeeInFlight = null;
let cachedDeliveryFee = null;

async function fetchPlatformDeliveryFee(forceRefresh = false) {
  if (!forceRefresh && cachedDeliveryFee !== null) {
    return cachedDeliveryFee;
  }
  if (!forceRefresh && deliveryFeeInFlight) {
    return deliveryFeeInFlight;
  }
  deliveryFeeInFlight = apiClient.get('/platform/delivery-fee')
    .then((res) => {
      const nextFee = Number(res?.data?.flat_delivery_fee);
      if (Number.isFinite(nextFee) && nextFee >= 0) {
        cachedDeliveryFee = nextFee;
        return nextFee;
      }
      return null;
    })
    .finally(() => {
      deliveryFeeInFlight = null;
    });
  return deliveryFeeInFlight;
}

export function CartProvider({ children }) {
  const { user, loading: authLoading } = useAuth();
  const userId = user?.user_id ?? user?.id ?? null;
  const cartScope = authLoading
    ? null
    : userId === null
      ? 'guest'
      : `user_${userId}`;
  const [storedCart, setStoredCart] = useState({ scope: null, value: createEmptyCartStorage() });
  const cart = useMemo(() => {
    if (cartScope === null) return createEmptyCartStorage();
    if (storedCart.scope === cartScope) return storedCart.value;
    return readCartStorage(
      typeof localStorage === 'undefined' ? null : localStorage,
      userId,
    );
  }, [cartScope, storedCart, userId]);

  const updateCartField = useCallback((field, updater) => {
    if (cartScope === null) return;
    setStoredCart((previous) => {
      const current = previous.scope === cartScope
        ? previous.value
        : readCartStorage(
            typeof localStorage === 'undefined' ? null : localStorage,
            userId,
          );
      const nextValue = typeof updater === 'function' ? updater(current[field]) : updater;
      if (previous.scope === cartScope && nextValue === current[field]) return previous;
      return { scope: cartScope, value: { ...current, [field]: nextValue } };
    });
  }, [cartScope, userId]);

  const updateItems = useCallback((updater) => updateCartField('items', updater), [updateCartField]);
  const setRestaurantFulfillmentState = useCallback(
    (updater) => updateCartField('restaurantFulfillment', updater),
    [updateCartField],
  );
  const updateRestaurantAddresses = useCallback(
    (updater) => updateCartField('restaurantAddresses', updater),
    [updateCartField],
  );
  const setRestaurantAddressModesState = useCallback(
    (updater) => updateCartField('restaurantAddressModes', updater),
    [updateCartField],
  );
  const setItemAddressesState = useCallback(
    (updater) => updateCartField('itemAddresses', updater),
    [updateCartField],
  );

  const items = cart.items;
  const restaurantFulfillment = cart.restaurantFulfillment;
  const restaurantAddresses = cart.restaurantAddresses;
  const restaurantAddressModes = cart.restaurantAddressModes;
  const itemAddresses = cart.itemAddresses;

  useEffect(() => {
    if (cartScope === null || storedCart.scope !== cartScope) return;
    writeCartStorage(
      typeof localStorage === 'undefined' ? null : localStorage,
      userId,
      storedCart.value,
    );
  }, [cartScope, storedCart, userId]);

  // Platform flat delivery fee (single source of truth from backend)
  const [platformDeliveryFee, setPlatformDeliveryFee] = useState(49);

  useEffect(() => {
    let active = true;
    const loadFee = async (forceRefresh = false) => {
      try {
        const nextFee = await fetchPlatformDeliveryFee(forceRefresh);
        if (active && nextFee !== null) {
          setPlatformDeliveryFee(nextFee);
        }
      } catch {
        // Keep fallback 49 until backend is reachable
      }
    };
    loadFee();
    const handleFeeUpdated = (event) => {
      const fee = Number(event?.detail?.flat_delivery_fee);
      if (Number.isFinite(fee) && fee >= 0) {
        cachedDeliveryFee = fee;
        setPlatformDeliveryFee(fee);
      } else {
        loadFee(true);
      }
    };
    window.addEventListener('salo:deliveryFeeUpdated', handleFeeUpdated);
    return () => {
      active = false;
      window.removeEventListener('salo:deliveryFeeUpdated', handleFeeUpdated);
    };
  }, []);

  // Track reactive saved addresses from addressService
  const [savedAddresses, setSavedAddresses] = useState(() => addressService.getAddresses());
  const [defaultAddress, setDefaultAddress] = useState(() => addressService.getDefaultAddress());
  const [addressesLoaded, setAddressesLoaded] = useState(() => addressService.isLoaded());

  useEffect(() => {
    if (typeof window === 'undefined') return undefined;
    const syncAddresses = () => {
      setSavedAddresses(addressService.getAddresses());
      setDefaultAddress(addressService.getDefaultAddress());
      setAddressesLoaded(addressService.isLoaded());
    };
    window.addEventListener(ADDRESSES_CHANGED_EVENT, syncAddresses);
    return () => window.removeEventListener(ADDRESSES_CHANGED_EVENT, syncAddresses);
  }, []);

  // Ensure default address is assigned into state for any new restaurant sub-order & line item,
  // and reconcile stored selections when saved addresses load or change.
  useEffect(() => {
    if (items.length === 0) return;

    updateRestaurantAddresses((prev) => {
      let changed = false;
      const next = { ...prev };
      items.forEach((item) => {
        const rId = item.restaurantId || 'unknown-restaurant';
        if (!(rId in next) || next[rId] === undefined) {
          if (defaultAddress) {
            next[rId] = defaultAddress;
            changed = true;
          }
          return;
        }
        if (next[rId] && addressesLoaded) {
          const matched = findAddressBySelectionId(savedAddresses, next[rId].id);
          if (!matched) {
            next[rId] = null;
            changed = true;
          } else if (matched !== next[rId]) {
            next[rId] = matched;
            changed = true;
          }
        }
      });
      return changed ? next : prev;
    });

    setItemAddressesState((prev) => {
      let changed = false;
      const next = { ...prev };
      const currentItemIds = new Set(items.map((i) => i.cartItemId));

      items.forEach((item) => {
        const rId = item.restaurantId || 'unknown-restaurant';
        if (!(item.cartItemId in next)) {
          const fallback = restaurantAddresses[rId] || defaultAddress;
          if (fallback) {
            next[item.cartItemId] = fallback;
            changed = true;
          }
        } else if (next[item.cartItemId] && addressesLoaded) {
          const matched = findAddressBySelectionId(savedAddresses, next[item.cartItemId].id);
          if (!matched) {
            next[item.cartItemId] = null;
            changed = true;
          } else if (matched !== next[item.cartItemId]) {
            next[item.cartItemId] = matched;
            changed = true;
          }
        }
      });

      Object.keys(next).forEach((cId) => {
        if (!currentItemIds.has(cId)) {
          delete next[cId];
          changed = true;
        }
      });

      return changed ? next : prev;
    });
  }, [
    items,
    restaurantAddresses,
    savedAddresses,
    defaultAddress,
    addressesLoaded,
    setItemAddressesState,
    updateRestaurantAddresses,
  ]);

  const addItem = useCallback((item) => {
    // item: { id, name, price, quantity, restaurantId, restaurantName, image, selectedAddOns: [] }
    const newCartItemId = `${item.id}-${Date.now()}-${Math.random().toString(36).substr(2, 4)}`;
    const rId = item.restaurantId || 'unknown-restaurant';
    const defaultAddr = customerService.getDefaultAddress();

    updateItems((prev) => {
      // Check if same item with same add-ons already exists
      const addOnsKey = JSON.stringify(item.selectedAddOns || []);
      const existingIdx = prev.findIndex(
        (i) => i.id === item.id && JSON.stringify(i.selectedAddOns || []) === addOnsKey
      );

      if (existingIdx > -1) {
        const copy = [...prev];
        copy[existingIdx].quantity += item.quantity || 1;
        return copy;
      }

      return [
        ...prev,
        {
          ...item,
          cartItemId: newCartItemId,
          quantity: item.quantity || 1,
        },
      ];
    });

    // Ensure restaurant and item have assigned addresses when a default exists
    updateRestaurantAddresses((prev) => {
      if (prev[rId] || !defaultAddr) return prev;
      return { ...prev, [rId]: defaultAddr };
    });

    setItemAddressesState((prev) => {
      const parentAddress = restaurantAddresses[rId] || defaultAddr;
      if (!parentAddress) return prev;
      return { ...prev, [newCartItemId]: parentAddress };
    });
  }, [restaurantAddresses, updateItems, setItemAddressesState, updateRestaurantAddresses]);

  const removeItem = useCallback((cartItemId) => {
    updateItems((prev) => prev.filter((i) => i.cartItemId !== cartItemId));
    setItemAddressesState((prev) => {
      if (!prev[cartItemId]) return prev;
      const copy = { ...prev };
      delete copy[cartItemId];
      return copy;
    });
  }, [updateItems, setItemAddressesState]);

  const updateQuantity = useCallback((cartItemId, newQty) => {
    if (newQty <= 0) {
      removeItem(cartItemId);
      return;
    }
    updateItems((prev) =>
      prev.map((item) => (item.cartItemId === cartItemId ? { ...item, quantity: newQty } : item))
    );
  }, [removeItem, updateItems]);

  const clearCart = useCallback(() => {
    updateItems([]);
    setItemAddressesState({});
  }, [updateItems, setItemAddressesState]);

  const setRestaurantFulfillment = useCallback((restaurantId, method) => {
    setRestaurantFulfillmentState((prev) => ({
      ...prev,
      [restaurantId]: method,
    }));
  }, [setRestaurantFulfillmentState]);

  const setRestaurantAddress = useCallback((restaurantId, address) => {
    updateRestaurantAddresses((prev) => ({
      ...prev,
      [restaurantId]: address,
    }));

    // In single mode or as primary address, sync all items of this restaurant
    setItemAddressesState((prev) => {
      let changed = false;
      const next = { ...prev };
      items.forEach((item) => {
        if (item.restaurantId === restaurantId) {
          next[item.cartItemId] = address;
          changed = true;
        }
      });
      return changed ? next : prev;
    });
  }, [items, setItemAddressesState, updateRestaurantAddresses]);

  const setRestaurantAddressMode = useCallback((restaurantId, mode) => {
    setRestaurantAddressModesState((prev) => ({
      ...prev,
      [restaurantId]: mode,
    }));

    // If reverting to 'single', sync all items of this restaurant to the restaurant's address
    if (mode === 'single') {
      const targetAddress = restaurantAddresses[restaurantId] || customerService.getDefaultAddress();
      if (targetAddress) {
        setItemAddressesState((prev) => {
          let changed = false;
          const next = { ...prev };
          items.forEach((item) => {
            if (item.restaurantId === restaurantId) {
              next[item.cartItemId] = targetAddress;
              changed = true;
            }
          });
          return changed ? next : prev;
        });
      }
    }
  }, [
    items,
    restaurantAddresses,
    setItemAddressesState,
    setRestaurantAddressModesState,
  ]);

  const setItemAddress = useCallback((cartItemId, address) => {
    setItemAddressesState((prev) => ({
      ...prev,
      [cartItemId]: address,
    }));
  }, [setItemAddressesState]);

  const setAllRestaurantsAddress = useCallback((address) => {
    if (!address) return;

    updateRestaurantAddresses((prev) => {
      const next = { ...prev };
      items.forEach((item) => {
        const rId = item.restaurantId || 'unknown-restaurant';
        next[rId] = address;
      });
      return next;
    });

    setRestaurantAddressModesState((prev) => {
      const next = { ...prev };
      items.forEach((item) => {
        const rId = item.restaurantId || 'unknown-restaurant';
        next[rId] = 'single';
      });
      return next;
    });

    setItemAddressesState((prev) => {
      const next = { ...prev };
      items.forEach((item) => {
        next[item.cartItemId] = address;
      });
      return next;
    });
  }, [
    items,
    setItemAddressesState,
    setRestaurantAddressModesState,
    updateRestaurantAddresses,
  ]);

  // Multi-restaurant group computation
  const restaurantGroups = useMemo(() => {
    const groupsMap = {};

    items.forEach((item) => {
      const rId = item.restaurantId || 'unknown-restaurant';
      if (!groupsMap[rId]) {
        const mode = restaurantAddressModes[rId] || 'single';
        const baseDeliveryFee = platformDeliveryFee;
        const groupAddress = rId in restaurantAddresses
          ? (restaurantAddresses[rId] ?? null)
          : (defaultAddress || null);

        groupsMap[rId] = {
          restaurantId: rId,
          restaurantName: item.restaurantName || 'Restaurant',
          items: [],
          subtotal: 0,
          baseDeliveryFee,
          deliveryFee: baseDeliveryFee,
          fulfillment: restaurantFulfillment[rId] || 'delivery',
          deliveryAddress: groupAddress,
          addressMode: mode,
          addressGroups: [],
        };
      }

      // Calculate add-on cost
      const addOnCost = (item.selectedAddOns || []).reduce((acc, a) => acc + (a.price || 0), 0);
      const itemTotal = (item.price + addOnCost) * item.quantity;
      // If item address is explicitly tracked (including unassigned null), respect it without silently falling back
      const assignedAddress = item.cartItemId in itemAddresses
        ? itemAddresses[item.cartItemId]
        : (groupsMap[rId].deliveryAddress || null);

      groupsMap[rId].items.push({
        ...item,
        unitTotal: item.price + addOnCost,
        itemTotal,
        deliveryAddress: assignedAddress,
      });

      groupsMap[rId].subtotal += itemTotal;
    });

    // Organize destination address groups and compute delivery fee per sub-order
    Object.values(groupsMap).forEach((group) => {
      if (group.fulfillment === 'pickup') {
        group.deliveryFee = 0;
        group.addressGroups = [];
        return;
      }

      if (group.addressMode === 'multiple') {
        const addrMap = {};
        group.items.forEach((item) => {
          const addr = item.deliveryAddress;
          const addrId = addr?.id || 'unassigned';
          if (!addrMap[addrId]) {
            addrMap[addrId] = {
              addressId: addrId,
              address: addr,
              items: [],
              subtotal: 0,
              deliveryFee: group.baseDeliveryFee,
            };
          }
          addrMap[addrId].items.push(item);
          addrMap[addrId].subtotal += item.itemTotal;
        });

        const addressGroups = Object.values(addrMap);
        group.addressGroups = addressGroups;
        group.deliveryFee = addressGroups.length * group.baseDeliveryFee;
      } else {
        group.deliveryFee = group.baseDeliveryFee;
        group.addressGroups = [
          {
            addressId: group.deliveryAddress?.id || 'unassigned',
            address: group.deliveryAddress,
            items: group.items,
            subtotal: group.subtotal,
            deliveryFee: group.baseDeliveryFee,
          },
        ];
      }
    });

    return Object.values(groupsMap);
  }, [items, restaurantFulfillment, restaurantAddresses, restaurantAddressModes, itemAddresses, defaultAddress, platformDeliveryFee]);

  // Overall totals
  const totalItemCount = useMemo(() => {
    return items.reduce((acc, item) => acc + item.quantity, 0);
  }, [items]);

  const itemsSubtotal = useMemo(() => {
    return restaurantGroups.reduce((acc, g) => acc + g.subtotal, 0);
  }, [restaurantGroups]);

  const totalDeliveryFees = useMemo(() => {
    return restaurantGroups.reduce((acc, g) => {
      return g.fulfillment === 'delivery' ? acc + g.deliveryFee : acc;
    }, 0);
  }, [restaurantGroups]);

  const grandTotal = useMemo(() => {
    return itemsSubtotal + totalDeliveryFees;
  }, [itemsSubtotal, totalDeliveryFees]);

  const value = {
    items,
    restaurantGroups,
    totalItemCount,
    itemsSubtotal,
    totalDeliveryFees,
    grandTotal,
    restaurantFulfillment,
    restaurantAddresses,
    restaurantAddressModes,
    itemAddresses,
    addItem,
    removeItem,
    updateQuantity,
    clearCart,
    setRestaurantFulfillment,
    setRestaurantAddress,
    setRestaurantAddressMode,
    setItemAddress,
    setAllRestaurantsAddress,
  };

  return <CartContext.Provider value={value}>{children}</CartContext.Provider>;
}

export default CartContext;
