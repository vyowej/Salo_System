import { useCallback, useEffect, useMemo, useState } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';
import OwnerLayout from '../../../layouts/OwnerLayout';
import ownerService from '../../../services/ownerService';
import Button from '../../../components/common/Button';
import Badge from '../../../components/common/Badge';
import Modal from '../../../components/common/Modal';
import WarningDialog from '../../../components/common/WarningDialog';
import ImageUploader from '../../../components/common/ImageUploader';
import RestaurantImage from '../../customer/components/RestaurantImage';
import { EmptyState, ErrorState, LoadingSpinner } from '../../../components/feedback';
import MenuPublishBar from '../components/MenuPublishBar';
import BulkAddCategoriesModal from '../components/BulkAddCategoriesModal';
import BulkAddItemsModal from '../components/BulkAddItemsModal';
import { useRestaurantAccess } from '../access/useRestaurantAccess';
import { INVENTORY_MENU_DISPLAY } from './inventoryMenuDisplayConfig';
import {
  MENU_AVAILABILITY,
  getMenuCustomerPrice,
  normalizeMenuCategories,
  normalizeMenuItem,
  validateMenuItem,
} from '../menu/menuData';
import '../../customer/components/MenuItemCard.css';
import './OwnerMenuPage.css';

const EMPTY_ITEM = {
  name: '',
  description: '',
  price: '',
  discountedPrice: '',
  category: '',
  availability: 'available',
  photo: null,
  preparationInfo: '',
  dietaryInfo: [],
  addOns: [],
};
const AVAILABILITY_LABELS = {
  available: 'Available',
  sold_out: 'Sold out',
  temporarily_unavailable: 'Temporarily unavailable',
  hidden: 'Hidden from customers',
};
const CONTROL_STYLE = {
  width: '100%',
  boxSizing: 'border-box',
  padding: '10px 12px',
  border: '1px solid var(--border-primary)',
  borderRadius: 'var(--radius-md)',
  background: 'var(--input-bg)',
  color: 'var(--text-primary)',
  font: 'inherit',
};

function createId(prefix) {
  return `${prefix}-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
}

function addOnGroup() {
  return { id: createId('addon'), name: '', minSelection: 0, maxSelection: 1, isAvailable: true, options: [{ name: '', price: 0, isAvailable: true }] };
}

function Field({ label, children, error }) {
  return (
    <label style={{ display: 'flex', flexDirection: 'column', gap: 6, color: 'var(--text-secondary)', fontSize: 'var(--font-size-sm)' }}>
      <span>{label}</span>
      {children}
      {error && <span className="form-error" role="alert">{error}</span>}
    </label>
  );
}

export default function OwnerMenuPage() {
  const access = useRestaurantAccess();
  const { selectedRestaurantId, selectedRestaurant, restaurants = [], hasMultipleBranches } = access;
  const location = useLocation();
  const navigate = useNavigate();
  const [menuItems, setMenuItems] = useState([]);
  const [categories, setCategories] = useState([]);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [categorySaving, setCategorySaving] = useState(false);
  const [error, setError] = useState('');
  const [warning, setWarning] = useState('');
  const [selectedCategory, setSelectedCategory] = useState('All');
  const [searchQuery, setSearchQuery] = useState('');
  const [availabilityFilter, setAvailabilityFilter] = useState('all');
  const [stockFilter, setStockFilter] = useState('all');
  const [modalOpen, setModalOpen] = useState(false);
  const [editingItem, setEditingItem] = useState(null);
  const [formData, setFormData] = useState(EMPTY_ITEM);
  const [selectedBranchIds, setSelectedBranchIds] = useState([]);
  const [copyModalOpen, setCopyModalOpen] = useState(false);
  const [mainBranchItems, setMainBranchItems] = useState([]);
  const [copySelectedIds, setCopySelectedIds] = useState([]);
  const [copyLoading, setCopyLoading] = useState(false);
  const [copySaving, setCopySaving] = useState(false);
  const [formErrors, setFormErrors] = useState({});
  const [deleteId, setDeleteId] = useState(null);
  const [categoryName, setCategoryName] = useState('');
  const [editingCategoryId, setEditingCategoryId] = useState(null);
  const [deleteCategory, setDeleteCategory] = useState(null);
  const [replacementCategoryId, setReplacementCategoryId] = useState('');
  const [publishStatus, setPublishStatus] = useState(null);
  const [publishBusy, setPublishBusy] = useState(false);
  const [bulkCategoriesOpen, setBulkCategoriesOpen] = useState(false);
  const [bulkItemsOpen, setBulkItemsOpen] = useState(false);
  const [openCategoryMenuId, setOpenCategoryMenuId] = useState(null);
  const [openItemMenuId, setOpenItemMenuId] = useState(null);
  const [dragCategoryIndex, setDragCategoryIndex] = useState(null);
  const [dragOverCategoryIndex, setDragOverCategoryIndex] = useState(null);

  useEffect(() => {
    if (!openCategoryMenuId && !openItemMenuId) return undefined;
    const handlePointerDown = (event) => {
      if (!event.target.closest('.owner-kebab-wrap')) {
        setOpenCategoryMenuId(null);
        setOpenItemMenuId(null);
      }
    };
    const handleKeyDown = (event) => {
      if (event.key === 'Escape') {
        setOpenCategoryMenuId(null);
        setOpenItemMenuId(null);
      }
    };
    document.addEventListener('mousedown', handlePointerDown);
    document.addEventListener('keydown', handleKeyDown);
    return () => {
      document.removeEventListener('mousedown', handlePointerDown);
      document.removeEventListener('keydown', handleKeyDown);
    };
  }, [openCategoryMenuId, openItemMenuId]);

  const loadMenu = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const [rawItems, rawCategories, rawPublishStatus] = await Promise.all([
        ownerService.fetchMenuItems(selectedRestaurantId),
        ownerService.fetchMenuCategories(selectedRestaurantId),
        ownerService.getMenuPublishStatus(selectedRestaurantId).catch(() => null),
      ]);
      const items = (rawItems || []).map((item) =>
        normalizeMenuItem({
          ...item,
          photo: item.photo_url ? { id: `item-${item.id}`, src: item.photo_url } : null,
        }),
      );
      setMenuItems(items);
      setCategories(normalizeMenuCategories({
        categories: (rawCategories || []).map((cat) => ({
          id: cat.id,
          name: cat.name,
          description: cat.description,
          visible: cat.is_active !== false,
          sortOrder: cat.sort_order ?? 0,
          itemsCount: cat.items_count ?? 0,
          publish_state: cat.publish_state || (cat.is_published ? 'published' : 'new'),
          is_published: Boolean(cat.is_published),
          published: cat.published || null,
        })),
      }));
      setPublishStatus(rawPublishStatus);
      setSelectedCategory('All');
    } catch (loadError) {
      setError(loadError.message || 'Unable to load menu data.');
    } finally {
      setLoading(false);
    }
  }, [selectedRestaurantId]);

  useEffect(() => {
    loadMenu();
  }, [loadMenu]);

  const canEditMenuForm = access.canAccess(['menu.items.edit'])
    || access.canAccess(['menu.pricing.manage'])
    || access.canAccess(['menu.photos.manage'])
    || access.canAccess(['menu.availability.manage'])
    || access.canAccess(['menu.addons.manage']);

  useEffect(() => {
    const requestedItemId = location.state?.inventoryEditMenuItemId;
    if (!requestedItemId || loading) return;

    navigate(location.pathname, { replace: true, state: null });
    const requestedItem = menuItems.find((item) => item.id === requestedItemId);
    if (!requestedItem) {
      setWarning(INVENTORY_MENU_DISPLAY.labels.menuEditNotFound);
      return;
    }
    if (!canEditMenuForm) {
      setWarning(INVENTORY_MENU_DISPLAY.labels.menuEditPermission);
      return;
    }
    openEditItem(requestedItem);
  }, [canEditMenuForm, loading, location.pathname, location.state, menuItems, navigate]);

  const categoryStats = useMemo(() => {
    const map = new Map();
    menuItems.forEach((item) => {
      const key = item.category || '';
      const entry = map.get(key) || { total: 0, active: 0 };
      entry.total += 1;
      if (item.availability === 'available') {
        entry.active += 1;
      }
      map.set(key, entry);
    });
    return map;
  }, [menuItems]);

  const filteredItems = useMemo(() => menuItems.filter((item) => {
    const categoryMatches = selectedCategory === 'All' || item.category === selectedCategory;
    const text = `${item.name} ${item.description || ''} ${(item.dietaryInfo || []).join(' ')}`.toLowerCase();
    const searchMatches = text.includes(searchQuery.trim().toLowerCase());
    const availabilityMatches = availabilityFilter === 'all' || item.availability === availabilityFilter;
    const tracked = item.stockQuantity !== null && item.stockQuantity !== undefined
      && item.stockQuantity !== '' && Number.isFinite(Number(item.stockQuantity));
    const stockMatches = stockFilter === 'all'
      || (stockFilter === 'untracked' && !tracked)
      || (stockFilter === 'in-stock' && tracked && Number(item.stockQuantity) > 0)
      || (stockFilter === 'out-of-stock' && tracked && Number(item.stockQuantity) <= 0);
    return categoryMatches && searchMatches && availabilityMatches && stockMatches;
  }), [availabilityFilter, menuItems, searchQuery, selectedCategory, stockFilter]);

  const isChildBranch = Boolean(
    selectedRestaurant?.parentRestaurantId
    || selectedRestaurant?.parent_restaurant_id
    || (hasMultipleBranches && restaurants.length > 1 && String(restaurants[0]?.id) !== String(selectedRestaurantId))
  );

  async function openCopyFromMainModal() {
    setCopyModalOpen(true);
    setCopyLoading(true);
    try {
      const mainItems = await ownerService.getMainBranchMenuItems(selectedRestaurantId);
      setMainBranchItems(mainItems);
      const existingNames = new Set(menuItems.map((i) => String(i.name || '').trim().toLowerCase()));
      setCopySelectedIds(
        mainItems
          .filter((i) => !existingNames.has(String(i.name || '').trim().toLowerCase()))
          .map((i) => i.id)
      );
    } catch (err) {
      setError(err?.message || 'Unable to load main branch menu items.');
    } finally {
      setCopyLoading(false);
    }
  }

  async function handleConfirmCopyFromMain() {
    if (copySaving || copySelectedIds.length === 0) return;
    setCopySaving(true);
    setError('');
    try {
      await ownerService.copyMenuFromMainBranch(selectedRestaurantId, copySelectedIds);
      setCopyModalOpen(false);
      await loadMenu();
    } catch (err) {
      setError(err?.message || 'Unable to copy menu items from main branch.');
    } finally {
      setCopySaving(false);
    }
  }

  function openAddItem() {
    if (!categories.length) {
      setWarning('Create a menu category before adding an item.');
      return;
    }
    setEditingItem(null);
    setFormData({ ...EMPTY_ITEM, category: categories[0].name });
    setSelectedBranchIds(selectedRestaurantId ? [String(selectedRestaurantId)] : []);
    setFormErrors({});
    setModalOpen(true);
  }

  function openEditItem(item) {
    setEditingItem(item);
    setFormData({
      ...EMPTY_ITEM,
      ...item,
      price: String(item.price),
      discountedPrice: item.discountedPrice === '' ? '' : String(item.discountedPrice ?? ''),
      dietaryInfo: [...(item.dietaryInfo || [])],
      addOns: structuredClone(item.addOns || []),
    });
    setFormErrors({});
    setModalOpen(true);
  }

  function canEditForm() {
    return access.canAccess(['menu.items.edit'])
      || access.canAccess(['menu.pricing.manage'])
      || access.canAccess(['menu.photos.manage'])
      || access.canAccess(['menu.availability.manage'])
      || access.canAccess(['menu.addons.manage']);
  }

  async function handleSaveItem(event) {
    event.preventDefault();
    if (saving) return;
    setError('');
    const canManagePricing = access.canAccess(['menu.pricing.manage']);
    const nextItem = { ...formData };
    if (editingItem) {
      if (!canManagePricing) {
        nextItem.price = editingItem.price;
      }
      if (!access.canAccess(['menu.availability.manage'])) nextItem.availability = editingItem.availability;
      if (!access.canAccess(['menu.photos.manage'])) nextItem.photo = editingItem.photo || null;
    }
    const validationErrors = validateMenuItem(nextItem, { canManagePricing: canManagePricing || !editingItem });
    if (Object.keys(validationErrors).length) {
      setFormErrors(validationErrors);
      return;
    }
    if (editingItem && !canEditForm()) {
      setWarning('You do not have permission to edit this menu item.');
      return;
    }
    if (!editingItem && !access.canAccess(['menu.items.create', 'menu.pricing.manage'])) {
      setWarning('Creating a menu item requires both item creation and pricing permissions.');
      return;
    }

    const matchedCategory = categories.find((c) => c.name === nextItem.category) || categories[0];
    if (!matchedCategory) {
      setFormErrors({ category: 'Create a menu category first.' });
      return;
    }

    setSaving(true);
    try {
      const photoFile = nextItem.photo?.file || null;
      const removePhoto = Boolean(editingItem?.photo && !nextItem.photo);
      const apiPayload = {
        menu_category_id: matchedCategory.id,
        item_name: nextItem.name.trim(),
        description: nextItem.description.trim(),
        base_price: Number(nextItem.price),
        availability_status: nextItem.availability,
        ...(editingItem ? {} : { target_branch_ids: selectedBranchIds }),
      };

      let savedItem = null;
      if (editingItem) {
        savedItem = await ownerService.updateMenuItemApi(selectedRestaurantId, editingItem.id, apiPayload, photoFile, removePhoto);
      } else {
        savedItem = await ownerService.createMenuItem(selectedRestaurantId, apiPayload, photoFile);
      }

      const targetItemId = editingItem?.id ?? savedItem?.id;
      if (targetItemId && access.canAccess(['menu.addons.manage']) && (nextItem.addOns.length > 0 || (editingItem?.addOns?.length || 0) > 0)) {
        const addOnGroupsPayload = nextItem.addOns.map((group, gIdx) => {
          const minSel = Math.max(0, Number(group.minSelection ?? 0));
          const maxSel = Math.max(1, minSel, Number(group.maxSelection ?? 1));
          return {
            group_name: String(group.name || '').trim(),
            is_required: minSel > 0,
            minimum_selections: minSel,
            maximum_selections: maxSel,
            sort_order: gIdx,
            options: (group.options || []).map((opt, oIdx) => ({
              option_name: String(opt.name || '').trim(),
              additional_price: Math.max(0, Number(opt.price || 0)),
              is_available: opt.isAvailable !== false,
              sort_order: oIdx,
            })),
          };
        });
        await ownerService.syncMenuItemAddOns(selectedRestaurantId, targetItemId, addOnGroupsPayload);
      }

      setModalOpen(false);
      await loadMenu();
    } catch (saveError) {
      const mapped = {};
      if (saveError?.errors && typeof saveError.errors === 'object') {
        Object.entries(saveError.errors).forEach(([k, msgs]) => {
          const msg = Array.isArray(msgs) ? msgs[0] : String(msgs);
          if (k === 'item_name') mapped.name = msg;
          else if (k === 'base_price') mapped.price = msg;
          else if (k === 'menu_category_id') mapped.category = msg;
          else if (k === 'availability_status') mapped.availability = msg;
          else mapped[k] = msg;
        });
        setFormErrors(mapped);
      }
      const firstErr = Object.values(mapped)[0];
      if (!firstErr) {
        setWarning(saveError.message || 'Unable to save the menu item.');
      }
    } finally {
      setSaving(false);
    }
  }

  async function closeItemModal() {
    setModalOpen(false);
  }

  function handlePhotoChange(photo) {
    setFormData((current) => ({ ...current, photo }));
  }

  async function updateAvailability(item, availability) {
    if (!access.canAccess(['menu.availability.manage'])) {
      setWarning('You do not have permission to change availability.');
      return;
    }
    try {
      await ownerService.updateMenuItemAvailability(selectedRestaurantId, item.id, availability);
      await loadMenu();
    } catch (updateError) {
      setWarning(updateError.message || 'Unable to update availability.');
    }
  }

  async function removeMenuItem(id) {
    if (!access.canAccess(['menu.items.delete'])) {
      setWarning('You do not have permission to remove menu items.');
      return;
    }
    try {
      await ownerService.deleteMenuItemApi(selectedRestaurantId, id);
      setDeleteId(null);
      await loadMenu();
    } catch (deleteError) {
      setDeleteId(null);
      setWarning(deleteError.message || 'Unable to remove the menu item.');
    }
  }

  async function saveCategories(nextCategories) {
    if (!access.canAccess(['menu.categories.manage'])) {
      setWarning('You do not have permission to manage menu categories.');
      return false;
    }
    try {
      const orderedIds = nextCategories.map((c) => c.id).filter((id) => typeof id === 'number');
      if (orderedIds.length) {
        await ownerService.reorderMenuCategories(selectedRestaurantId, orderedIds);
      }
      await loadMenu();
      return true;
    } catch (saveError) {
      setWarning(saveError.message || 'Unable to save menu categories.');
      return false;
    }
  }

  async function submitCategory(event) {
    event.preventDefault();
    if (categorySaving) return;
    const name = categoryName.trim();
    if (!name) {
      setWarning('Enter a category name.');
      return;
    }
    if (categories.some((category) => category.name.toLowerCase() === name.toLowerCase()
      && category.id !== editingCategoryId)) {
      setWarning('A category with that name already exists.');
      return;
    }
    setCategorySaving(true);
    try {
      const toUiCategory = (cat) => ({
        id: cat.id,
        name: cat.name,
        description: cat.description,
        visible: cat.is_active !== false,
        sortOrder: cat.sort_order ?? 0,
        itemsCount: cat.items_count ?? 0,
        publish_state: cat.publish_state || (cat.is_published ? 'published' : 'new'),
        is_published: Boolean(cat.is_published),
        published: cat.published || null,
      });

      if (editingCategoryId) {
        const updated = await ownerService.updateMenuCategory(selectedRestaurantId, editingCategoryId, { category_name: name });
        if (updated) {
          setCategories((prev) => prev.map((cat) => (cat.id === editingCategoryId ? toUiCategory(updated) : cat)));
        }
      } else {
        const created = await ownerService.createMenuCategory(selectedRestaurantId, { category_name: name });
        if (created) {
          setCategories((prev) => [...prev, toUiCategory(created)]);
        }
      }
      setCategoryName('');
      setEditingCategoryId(null);
      ownerService.getMenuPublishStatus(selectedRestaurantId).then(setPublishStatus).catch(() => {});
    } catch (saveError) {
      const msg = saveError?.errors?.category_name?.[0] || saveError.message || 'Unable to save category.';
      setWarning(msg);
    } finally {
      setCategorySaving(false);
    }
  }

  async function confirmDeleteCategory() {
    if (!deleteCategory || saving) return;
    setSaving(true);
    try {
      await ownerService.deleteMenuCategory(selectedRestaurantId, deleteCategory.id);
      setDeleteCategory(null);
      setReplacementCategoryId('');
      await loadMenu();
    } catch (deleteError) {
      setDeleteCategory(null);
      setWarning(deleteError.message || 'Unable to remove the category.');
    } finally {
      setSaving(false);
    }
  }

  function updateAddOnGroup(groupIndex, patch) {
    setFormData((current) => ({
      ...current,
      addOns: current.addOns.map((group, index) => index === groupIndex ? { ...group, ...patch } : group),
    }));
  }

  function updateAddOnOption(groupIndex, optionIndex, patch) {
    setFormData((current) => ({
      ...current,
      addOns: current.addOns.map((group, index) => index === groupIndex
        ? { ...group, options: group.options.map((option, optionPosition) => optionPosition === optionIndex ? { ...option, ...patch } : option) }
        : group),
    }));
  }

  async function restoreMenuItem(id) {
    try {
      await ownerService.restoreMenuItem(selectedRestaurantId, id);
      await loadMenu();
    } catch (restoreError) {
      setWarning(restoreError.message || 'Unable to restore the menu item.');
    }
  }

  async function restoreCategory(id) {
    try {
      await ownerService.restoreMenuCategory(selectedRestaurantId, id);
      await loadMenu();
    } catch (restoreError) {
      setWarning(restoreError.message || 'Unable to restore the category.');
    }
  }

  async function handlePublishMenu() {
    setPublishBusy(true);
    try {
      await ownerService.publishMenu(selectedRestaurantId);
      await loadMenu();
    } finally {
      setPublishBusy(false);
    }
  }

  async function handleUnpublishRestaurant(reason) {
    setPublishBusy(true);
    try {
      await ownerService.unpublishRestaurant(selectedRestaurantId, reason);
      await loadMenu();
    } finally {
      setPublishBusy(false);
    }
  }

  async function handleDiscardChanges() {
    setPublishBusy(true);
    try {
      await ownerService.discardMenuChanges(selectedRestaurantId);
      await loadMenu();
    } finally {
      setPublishBusy(false);
    }
  }

  async function handlePreviewMenu() {
    return ownerService.getMenuPreview(selectedRestaurantId);
  }

  if (loading) return <OwnerLayout><LoadingSpinner size="lg" label="Loading menu..." /></OwnerLayout>;
  if (error && menuItems.length === 0 && categories.length === 0) {
    return <OwnerLayout><ErrorState description={error} onRetry={loadMenu} /></OwnerLayout>;
  }

  return (
    <OwnerLayout>
      <div className="owner-menu-page">
      {access.canAccess(['menu.items.create', 'menu.pricing.manage']) && (
        <div className="owner-menu-top-actions">
          {isChildBranch && (
            <Button variant="outline" size="md" onClick={openCopyFromMainModal}>Copy from Main Branch</Button>
          )}
          {access.canAccess(['menu.items.create']) && categories.length > 0 && (
            <Button variant="outline" size="md" onClick={() => setBulkItemsOpen(true)}>Add multiple items</Button>
          )}
          <Button variant="primary" size="md" onClick={openAddItem}>+ Add New Item</Button>
        </div>
      )}

      <MenuPublishBar
        publishStatus={publishStatus}
        canPublish={access.canAccess(['menu.publish'])}
        busy={publishBusy}
        onPublish={handlePublishMenu}
        onUnpublish={handleUnpublishRestaurant}
        onDiscard={handleDiscardChanges}
        onPreview={handlePreviewMenu}
        onOpenCustomerPreview={() => navigate(`/owner/preview/${selectedRestaurantId || ''}`)}
      />

      {!loading && menuItems.length === 0 && (
        <div
          role="status"
          style={{
            marginBottom: 16,
            padding: '12px 16px',
            borderRadius: 10,
            background: '#fffbeb',
            border: '1px solid #fde68a',
            color: '#92400e',
            fontSize: 14,
          }}
        >
          <strong>Not visible to customers yet:</strong> Add at least 1 menu item to make this restaurant automatically appear on the customer ordering page.
        </div>
      )}

      <section className="owner-cat-card" aria-label="Menu categories">
        <div className="owner-cat-card__header">
          <div>
            <h2 className="owner-cat-card__title">
              Menu categories <span className="owner-cat-card__count">({categories.length})</span>
            </h2>
            <p className="owner-cat-card__sub">
              Click a category to filter dishes, drag to reorder, or use the menu to rename, hide, or remove.
            </p>
          </div>
          {access.canAccess(['menu.categories.manage']) && !editingCategoryId && (
            <Button type="button" variant="outline" size="sm" disabled={categorySaving} onClick={() => setBulkCategoriesOpen(true)}>
              Add multiple
            </Button>
          )}
        </div>

        {categories.length === 0 ? (
          <p style={{ color: 'var(--text-muted)', margin: 0, fontSize: 'var(--font-size-sm)' }}>
            No categories yet. Add one before creating menu items.
          </p>
        ) : (
          <div className="owner-cat-grid">
            {categories.map((category, index) => {
              const canManageCats = access.canAccess(['menu.categories.manage']);
              const isMenuOpen = openCategoryMenuId === category.id;
              const isSelected = selectedCategory === category.name;
              const stats = categoryStats.get(category.name) || { total: category.itemsCount ?? 0, active: 0 };

              return (
                <div
                  key={category.id}
                  draggable={canManageCats}
                  onDragStart={() => setDragCategoryIndex(index)}
                  onDragOver={(event) => {
                    if (!canManageCats || dragCategoryIndex === null) return;
                    event.preventDefault();
                    if (dragOverCategoryIndex !== index) {
                      setDragOverCategoryIndex(index);
                    }
                  }}
                  onDragLeave={() => {
                    if (dragOverCategoryIndex === index) setDragOverCategoryIndex(null);
                  }}
                  onDrop={(event) => {
                    event.preventDefault();
                    if (dragCategoryIndex === null || dragCategoryIndex === index) {
                      setDragCategoryIndex(null);
                      setDragOverCategoryIndex(null);
                      return;
                    }
                    const next = [...categories];
                    const [moved] = next.splice(dragCategoryIndex, 1);
                    next.splice(index, 0, moved);
                    setDragCategoryIndex(null);
                    setDragOverCategoryIndex(null);
                    saveCategories(next);
                  }}
                  onDragEnd={() => {
                    setDragCategoryIndex(null);
                    setDragOverCategoryIndex(null);
                  }}
                  onClick={(event) => {
                    if (event.target.closest('.owner-kebab-wrap, .owner-cat-drag-handle')) return;
                    setSelectedCategory((prev) => (prev === category.name ? 'All' : category.name));
                  }}
                  className={[
                    'owner-cat-tile',
                    isSelected ? 'is-selected' : '',
                    !category.visible ? 'is-hidden' : '',
                    isMenuOpen ? 'is-menu-open' : '',
                    dragCategoryIndex === index ? 'is-dragging' : '',
                    dragOverCategoryIndex === index && dragCategoryIndex !== index ? 'is-drag-over' : '',
                  ].filter(Boolean).join(' ')}
                >
                  <div className="owner-cat-tile__top">
                    <div className="owner-cat-tile__title-wrap">
                      {canManageCats && (
                        <span className="owner-cat-drag-handle" title="Drag to reorder" aria-hidden="true">
                          ⋮⋮
                        </span>
                      )}
                      <span className={`owner-cat-name${category.visible ? '' : ' is-hidden'}`} title={category.name}>
                        {category.name}
                      </span>
                    </div>

                    {canManageCats && (
                      <div className="owner-kebab-wrap">
                        <button
                          type="button"
                          className="owner-kebab-btn owner-kebab-btn--sm"
                          aria-label={`Actions for ${category.name}`}
                          aria-expanded={isMenuOpen}
                          aria-haspopup="menu"
                          onClick={(event) => {
                            event.stopPropagation();
                            setOpenItemMenuId(null);
                            setOpenCategoryMenuId(isMenuOpen ? null : category.id);
                          }}
                        >
                          <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                            <circle cx="5" cy="12" r="2" />
                            <circle cx="12" cy="12" r="2" />
                            <circle cx="19" cy="12" r="2" />
                          </svg>
                        </button>

                        {isMenuOpen && (
                          <div className="owner-kebab-menu" role="menu">
                            {category.publish_state === 'pending_delete' && (
                              <button
                                type="button"
                                role="menuitem"
                                className="owner-kebab-item"
                                onClick={() => {
                                  setOpenCategoryMenuId(null);
                                  restoreCategory(category.id);
                                }}
                              >
                                Undo remove
                              </button>
                            )}
                            <button
                              type="button"
                              role="menuitem"
                              className="owner-kebab-item"
                              onClick={() => {
                                setOpenCategoryMenuId(null);
                                setEditingCategoryId(category.id);
                                setCategoryName(category.name);
                              }}
                            >
                              Rename
                            </button>
                            <button
                              type="button"
                              role="menuitem"
                              className="owner-kebab-item"
                              onClick={() => {
                                setOpenCategoryMenuId(null);
                                saveCategories(categories.map((entry) => entry.id === category.id ? { ...entry, visible: !entry.visible } : entry));
                              }}
                            >
                              {category.visible ? 'Hide from customers' : 'Show to customers'}
                            </button>
                            <button
                              type="button"
                              role="menuitem"
                              className="owner-kebab-item"
                              disabled={index === 0}
                              onClick={() => {
                                setOpenCategoryMenuId(null);
                                saveCategories(categories.map((entry, order) => order === index ? categories[index - 1] : order === index - 1 ? categories[index] : entry));
                              }}
                            >
                              Move up
                            </button>
                            <button
                              type="button"
                              role="menuitem"
                              className="owner-kebab-item"
                              disabled={index === categories.length - 1}
                              onClick={() => {
                                setOpenCategoryMenuId(null);
                                saveCategories(categories.map((entry, order) => order === index ? categories[index + 1] : order === index + 1 ? categories[index] : entry));
                              }}
                            >
                              Move down
                            </button>
                            <button
                              type="button"
                              role="menuitem"
                              className="owner-kebab-item is-danger"
                              onClick={() => {
                                setOpenCategoryMenuId(null);
                                setDeleteCategory(category);
                                setReplacementCategoryId(categories.find((entry) => entry.id !== category.id)?.id || '');
                              }}
                            >
                              Remove
                            </button>
                          </div>
                        )}
                      </div>
                    )}
                  </div>

                  <div className="owner-cat-tile__meta">
                    <span className="owner-cat-tile__stats">
                      {stats.total} {stats.total === 1 ? 'item' : 'items'} · {stats.active} active
                    </span>
                    <div className="owner-cat-tile__badges">
                      {category.visible ? (
                        <span className="owner-cat-vis-dot is-visible">Visible</span>
                      ) : (
                        <Badge variant="default" size="sm">Hidden</Badge>
                      )}
                      {category.publish_state === 'new' && <Badge variant="default" size="sm">Draft</Badge>}
                      {category.publish_state === 'modified' && <Badge variant="warning" size="sm">Edited</Badge>}
                      {category.publish_state === 'pending_delete' && <Badge variant="danger" size="sm">Will be removed</Badge>}
                    </div>
                  </div>
                </div>
              );
            })}
          </div>
        )}

        {access.canAccess(['menu.categories.manage']) && (
          <form onSubmit={submitCategory} className="owner-cat-form">
            <input
              aria-label="Category name"
              value={categoryName}
              onChange={(event) => setCategoryName(event.target.value)}
              placeholder="New category name"
              className="owner-cat-form__input"
              disabled={categorySaving}
            />
            <Button type="submit" variant="primary" size="sm" loading={categorySaving} disabled={categorySaving}>
              {editingCategoryId ? (categorySaving ? 'Saving...' : 'Save category') : (categorySaving ? 'Adding...' : 'Add category')}
            </Button>
            {editingCategoryId && (
              <Button type="button" variant="ghost" size="sm" disabled={categorySaving} onClick={() => { setEditingCategoryId(null); setCategoryName(''); }}>
                Cancel
              </Button>
            )}
          </form>
        )}
      </section>

      <div className="owner-menu-toolbar">
        <div className="owner-menu-toolbar__controls">
          <input
            aria-label="Search menu"
            type="search"
            placeholder="Search dish, ingredients, or dietary info..."
            value={searchQuery}
            onChange={(event) => setSearchQuery(event.target.value)}
            className="owner-menu-toolbar__search"
          />
          <select
            aria-label="Filter by availability"
            value={availabilityFilter}
            onChange={(event) => setAvailabilityFilter(event.target.value)}
            className="owner-menu-toolbar__select"
          >
            <option value="all">All availability</option>
            {MENU_AVAILABILITY.map((status) => <option key={status} value={status}>{AVAILABILITY_LABELS[status]}</option>)}
          </select>
          <select
            aria-label="Filter by stock"
            value={stockFilter}
            onChange={(event) => setStockFilter(event.target.value)}
            className="owner-menu-toolbar__select"
          >
            <option value="all">All stock</option>
            <option value="untracked">Not tracked</option>
            <option value="in-stock">In stock</option>
            <option value="out-of-stock">Out of stock</option>
          </select>
        </div>

        <div className="owner-menu-cat-pills">
          {['All', ...categories.map((category) => category.name)].map((name) => (
            <button
              key={name}
              type="button"
              onClick={() => setSelectedCategory(name)}
              aria-pressed={selectedCategory === name}
              className={`owner-menu-cat-pill${selectedCategory === name ? ' is-active' : ''}`}
            >
              {name}
            </button>
          ))}
        </div>
      </div>

      {filteredItems.length === 0 ? (
        <EmptyState title={menuItems.length ? 'No menu items match these filters' : 'No menu items yet'} description={menuItems.length ? 'Try another category or clear the search and filters.' : 'Create a category, then add a menu item.'} />
      ) : (
        <div className="owner-menu-grid">
          {filteredItems.map((item) => {
            const isUnavailable = item.availability !== 'available';
            const isItemMenuOpen = openItemMenuId === item.id;
            const initials = item.name
              ? item.name.split(/\s+/).slice(0, 2).map((w) => w[0]).join('').toUpperCase()
              : '?';
            const hasStock = item.stockQuantity !== null && item.stockQuantity !== undefined && item.stockQuantity !== '' && Number.isFinite(Number(item.stockQuantity));

            return (
              <article
                key={item.id}
                className={`mic-card owner-menu-card${isUnavailable ? ' mic-card--soldout' : ''}${item.availability === 'hidden' ? ' owner-menu-card--hidden' : ''}`}
                aria-label={item.name}
              >
                <div className="mic-photo-wrap">
                  <RestaurantImage
                    image={item.photo}
                    alt={item.photo?.alt || item.name}
                    fallback={item.image || initials}
                    className="mic-photo-img"
                  />

                  {isUnavailable && (
                    <div className="mic-soldout-overlay">
                      <span className="mic-soldout-pill">{AVAILABILITY_LABELS[item.availability]}</span>
                    </div>
                  )}

                  <div className="owner-menu-card__photo-badges">
                    <div className="owner-menu-card__badge-group">
                      {item.publish_state === 'new' && <Badge variant="default" size="sm">New draft</Badge>}
                      {item.publish_state === 'modified' && <Badge variant="warning" size="sm">Edited</Badge>}
                      {item.publish_state === 'pending_delete' && <Badge variant="danger" size="sm">Will be removed</Badge>}
                    </div>
                    {!isUnavailable && (
                      <Badge variant="success" size="sm">Available</Badge>
                    )}
                  </div>
                </div>

                <div className="mic-body">
                  <div className="owner-menu-card__meta-row">
                    <span>{item.category}</span>
                    <span className="owner-menu-card__stock">
                      {hasStock ? `${item.stockQuantity} in stock` : 'Untracked'}
                    </span>
                  </div>

                  <div className="mic-name-row">
                    <span className="mic-name">{item.name}</span>
                    <span className="mic-price">
                      {item.discountedPrice && (
                        <span className="mic-price-original">₱{item.price.toLocaleString('en-PH')}</span>
                      )}
                      ₱{getMenuCustomerPrice(item).toLocaleString('en-PH')}
                    </span>
                  </div>

                  {item.publish_state === 'modified' && item.published?.price != null && Number(item.published.price) !== Number(item.price) && (
                    <div className="owner-menu-card__price-diff">
                      Live: ₱{Number(item.published.price).toLocaleString('en-PH')} → Draft: ₱{Number(item.price).toLocaleString('en-PH')}
                    </div>
                  )}

                  {item.description && (
                    <p className="mic-desc">{item.description}</p>
                  )}

                  {item.dietaryInfo.length > 0 && (
                    <p className="owner-menu-card__dietary">{item.dietaryInfo.join(' · ')}</p>
                  )}
                </div>

                {deleteId === item.id ? (
                  <div role="alertdialog" aria-label={`Remove ${item.name}?`} className="owner-menu-card__delete-confirm">
                    <span style={{ flex: 1, fontSize: 12, fontWeight: 600 }}>Remove this item?</span>
                    <Button variant="danger" size="sm" onClick={() => removeMenuItem(item.id)}>Remove</Button>
                    <Button variant="ghost" size="sm" onClick={() => setDeleteId(null)}>Cancel</Button>
                  </div>
                ) : (
                  <div className="owner-menu-card__footer">
                    {access.canAccess(['menu.availability.manage']) && (
                      <select
                        title="Applies immediately (live)"
                        aria-label={`Availability for ${item.name}`}
                        value={item.availability}
                        onChange={(event) => updateAvailability(item, event.target.value)}
                        className="owner-menu-card__avail-select"
                      >
                        {MENU_AVAILABILITY.map((status) => <option key={status} value={status}>{AVAILABILITY_LABELS[status]}</option>)}
                      </select>
                    )}

                    {(canEditForm() || access.canAccess(['menu.items.delete'])) && (
                      <div className="owner-menu-card__actions">
                        {canEditForm() && (
                          <Button variant="outline" size="sm" onClick={() => openEditItem(item)}>
                            Edit
                          </Button>
                        )}
                        {(access.canAccess(['menu.items.delete']) || item.publish_state === 'pending_delete') && (
                          <div className="owner-kebab-wrap">
                            <button
                              type="button"
                              className="owner-kebab-btn"
                              aria-label={`More actions for ${item.name}`}
                              aria-expanded={isItemMenuOpen}
                              aria-haspopup="menu"
                              onClick={() => {
                                setOpenCategoryMenuId(null);
                                setOpenItemMenuId(isItemMenuOpen ? null : item.id);
                              }}
                            >
                              <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <circle cx="5" cy="12" r="2" />
                                <circle cx="12" cy="12" r="2" />
                                <circle cx="19" cy="12" r="2" />
                              </svg>
                            </button>

                            {isItemMenuOpen && (
                              <div className="owner-kebab-menu owner-kebab-menu--up" role="menu">
                                {item.publish_state === 'pending_delete' ? (
                                  <button
                                    type="button"
                                    role="menuitem"
                                    className="owner-kebab-item"
                                    onClick={() => {
                                      setOpenItemMenuId(null);
                                      restoreMenuItem(item.id);
                                    }}
                                  >
                                    Undo remove
                                  </button>
                                ) : (
                                  access.canAccess(['menu.items.delete']) && (
                                    <button
                                      type="button"
                                      role="menuitem"
                                      className="owner-kebab-item is-danger"
                                      onClick={() => {
                                        setOpenItemMenuId(null);
                                        setDeleteId(item.id);
                                      }}
                                    >
                                      Remove item
                                    </button>
                                  )
                                )}
                              </div>
                            )}
                          </div>
                        )}
                      </div>
                    )}
                  </div>
                )}
              </article>
            );
          })}
        </div>
      )}

      <Modal open={modalOpen} onClose={() => !saving && closeItemModal()} title={editingItem ? 'Edit menu item' : 'Add menu item'} size="lg" footer={
        <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 10, width: '100%' }}>
          <Button variant="ghost" onClick={closeItemModal} disabled={saving}>Cancel</Button>
          <Button variant="primary" onClick={handleSaveItem} loading={saving}>{editingItem ? 'Save changes' : 'Add to menu'}</Button>
        </div>
      }>
        <form onSubmit={handleSaveItem} style={{ display: 'flex', flexDirection: 'column', gap: 16 }}>
          {formErrors.name && <p className="form-error" role="alert">{formErrors.name}</p>}
          {(!editingItem || access.canAccess(['menu.items.edit'])) && <Field label="Item name">
            <input required value={formData.name} onChange={(event) => setFormData({ ...formData, name: event.target.value })} style={CONTROL_STYLE} />
          </Field>}
          {(!editingItem || access.canAccess(['menu.items.edit'])) && <Field label="Description">
            <textarea rows={3} value={formData.description} onChange={(event) => setFormData({ ...formData, description: event.target.value })} style={CONTROL_STYLE} />
          </Field>}
          {(!editingItem || access.canAccess(['menu.items.edit'])) && <Field label="Category" error={formErrors.category}>
            <select required value={formData.category} onChange={(event) => setFormData({ ...formData, category: event.target.value })} style={CONTROL_STYLE}>
              {categories.filter((category) => category.visible || category.name === formData.category).map((category) => <option key={category.id} value={category.name}>{category.name}{category.visible ? '' : ' (hidden)'}</option>)}
            </select>
          </Field>}
          {access.canAccess(['menu.pricing.manage']) && (
            <Field label="Price (₱)" error={formErrors.price}>
              <input type="number" min="0.01" step="0.01" required value={formData.price} onChange={(event) => setFormData({ ...formData, price: event.target.value })} style={CONTROL_STYLE} />
            </Field>
          )}
          {access.canAccess(['menu.availability.manage']) && <Field label="Availability" error={formErrors.availability}>
            <select value={formData.availability} onChange={(event) => setFormData({ ...formData, availability: event.target.value })} style={CONTROL_STYLE}>
              {MENU_AVAILABILITY.map((status) => <option key={status} value={status}>{AVAILABILITY_LABELS[status]}</option>)}
            </select>
          </Field>}
          {access.canAccess(['menu.photos.manage']) && <ImageUploader id="menu-item-photo" label="Menu item photo" value={formData.photo} onChange={handlePhotoChange} deferCleanup />}
          {!editingItem && hasMultipleBranches && restaurants.length > 1 && (
            <section style={{ borderTop: '1px solid var(--border-secondary)', paddingTop: 12 }}>
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 8 }}>
                <strong style={{ fontSize: 'var(--font-size-sm)' }}>Available at Branches</strong>
                <button
                  type="button"
                  onClick={() => {
                    const allIds = restaurants.map((r) => String(r.id));
                    setSelectedBranchIds(selectedBranchIds.length === allIds.length ? [String(selectedRestaurantId)] : allIds);
                  }}
                  style={{ background: 'none', border: 'none', color: 'var(--accent, #f36b2b)', fontSize: 12, fontWeight: 600, cursor: 'pointer' }}
                >
                  {selectedBranchIds.length === restaurants.length ? 'Reset to current' : 'Select All'}
                </button>
              </div>
              <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(180px, 1fr))', gap: 8 }}>
                {restaurants.map((branch) => {
                  const idStr = String(branch.id);
                  const checked = selectedBranchIds.includes(idStr);
                  return (
                    <label key={idStr} style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 13, cursor: 'pointer' }}>
                      <input
                        type="checkbox"
                        checked={checked}
                        onChange={(e) => {
                          if (e.target.checked) {
                            setSelectedBranchIds((prev) => (prev.includes(idStr) ? prev : [...prev, idStr]));
                          } else {
                            setSelectedBranchIds((prev) => prev.filter((id) => id !== idStr));
                          }
                        }}
                      />
                      <span>{branch.branchName || branch.name}</span>
                    </label>
                  );
                })}
              </div>
            </section>
          )}
          {access.canAccess(['menu.addons.manage']) && (
            <section className="owner-addon-section">
              <div className="owner-addon-section__header">
                <div>
                  <h3 className="owner-addon-section__title">Add-on groups</h3>
                  <p className="owner-addon-section__subtitle">
                    Group optional or required customizations (sizes, toppings, boosters).
                  </p>
                </div>
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={() => setFormData({ ...formData, addOns: [...formData.addOns, addOnGroup()] })}
                >
                  + Add group
                </Button>
              </div>

              {formData.addOns.map((group, groupIndex) => (
                <div key={group.id || groupIndex} className="owner-addon-group">
                  <div className="owner-addon-group__head">
                    <h4 className="owner-addon-group__title">
                      {group.name ? group.name : `Add-on group ${groupIndex + 1}`}
                    </h4>
                    <div className="owner-addon-group__head-actions">
                      <label className="owner-addon-toggle">
                        <input
                          type="checkbox"
                          checked={group.isAvailable !== false}
                          onChange={(event) => updateAddOnGroup(groupIndex, { isAvailable: event.target.checked })}
                        />
                        <span>Available to customers</span>
                      </label>
                      <Button
                        type="button"
                        variant="danger-outline"
                        size="sm"
                        onClick={() => setFormData({ ...formData, addOns: formData.addOns.filter((_, index) => index !== groupIndex) })}
                      >
                        Remove
                      </Button>
                    </div>
                  </div>

                  {formErrors[`addOnGroup${groupIndex}`] && (
                    <p className="form-error" role="alert">{formErrors[`addOnGroup${groupIndex}`]}</p>
                  )}

                  <div className="owner-addon-group__fields">
                    <Field label="Group name">
                      <input
                        value={group.name}
                        placeholder="e.g. Salad Boosters"
                        onChange={(event) => updateAddOnGroup(groupIndex, { name: event.target.value })}
                        style={CONTROL_STYLE}
                      />
                    </Field>
                    <Field label="Selection">
                      <select
                        value={Number(group.minSelection) > 0 ? 'required' : 'optional'}
                        onChange={(event) => updateAddOnGroup(groupIndex, { minSelection: event.target.value === 'required' ? Math.max(1, Number(group.minSelection) || 0) : 0 })}
                        style={CONTROL_STYLE}
                      >
                        <option value="required">Required</option>
                        <option value="optional">Optional</option>
                      </select>
                    </Field>
                    <Field label="Min">
                      <input
                        type="number"
                        min="0"
                        value={group.minSelection}
                        onChange={(event) => updateAddOnGroup(groupIndex, { minSelection: Number(event.target.value) })}
                        style={CONTROL_STYLE}
                      />
                    </Field>
                    <Field label="Max">
                      <input
                        type="number"
                        min="1"
                        value={group.maxSelection}
                        onChange={(event) => updateAddOnGroup(groupIndex, { maxSelection: Number(event.target.value) })}
                        style={CONTROL_STYLE}
                      />
                    </Field>
                  </div>

                  <div className="owner-addon-options">
                    {group.options.length > 0 && (
                      <div className="owner-addon-options__head" aria-hidden="true">
                        <span>Option name</span>
                        <span>Extra price (₱)</span>
                        <span style={{ textAlign: 'center' }}>Available</span>
                        <span />
                      </div>
                    )}

                    {group.options.map((option, optionIndex) => (
                      <div key={`${group.id || groupIndex}-${optionIndex}`} className="owner-addon-options__row">
                        <input
                          aria-label={`Option ${optionIndex + 1} name`}
                          placeholder="e.g. Extra Grilled Chicken"
                          value={option.name}
                          onChange={(event) => updateAddOnOption(groupIndex, optionIndex, { name: event.target.value })}
                          style={CONTROL_STYLE}
                        />
                        <input
                          aria-label={`Option ${optionIndex + 1} extra price`}
                          type="number"
                          min="0"
                          step="0.01"
                          value={option.price}
                          onChange={(event) => updateAddOnOption(groupIndex, optionIndex, { price: event.target.value })}
                          style={CONTROL_STYLE}
                        />
                        <label className="owner-addon-options__avail">
                          <input
                            type="checkbox"
                            aria-label={`Option ${optionIndex + 1} available`}
                            checked={option.isAvailable !== false}
                            onChange={(event) => updateAddOnOption(groupIndex, optionIndex, { isAvailable: event.target.checked })}
                          />
                          <span className="owner-addon-options__avail-label">Available</span>
                        </label>
                        <button
                          type="button"
                          className="owner-addon-remove-btn"
                          aria-label={`Remove option ${option.name || optionIndex + 1}`}
                          title="Remove option"
                          onClick={() => updateAddOnGroup(groupIndex, { options: group.options.filter((_, index) => index !== optionIndex) })}
                        >
                          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                            <polyline points="3 6 5 6 21 6" />
                            <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6" />
                            <path d="M10 11v6" />
                            <path d="M14 11v6" />
                            <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2" />
                          </svg>
                        </button>
                      </div>
                    ))}

                    <div>
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => updateAddOnGroup(groupIndex, { options: [...group.options, { name: '', price: 0, isAvailable: true }] })}
                      >
                        + Add option
                      </Button>
                    </div>
                  </div>
                </div>
              ))}

              {formData.addOns.length > 0 && (
                <div role="region" aria-label="Customer add-on preview" className="owner-addon-preview">
                  <div className="owner-addon-preview__head">
                    <strong style={{ fontSize: 'var(--font-size-sm)' }}>Customer customization preview</strong>
                    <Badge variant="default" size="sm">Live preview</Badge>
                  </div>
                  {formData.addOns.filter((group) => group.isAvailable !== false).map((group, groupIndex) => (
                    <div key={group.id || groupIndex} style={{ marginTop: 4 }}>
                      <div style={{ display: 'flex', justifyContent: 'space-between', gap: 8, fontSize: 12, fontWeight: 600 }}>
                        <span>{group.name || 'Unnamed group'}</span>
                        <span style={{ color: 'var(--text-secondary)' }}>
                          {Number(group.minSelection) > 0 ? `Choose at least ${group.minSelection}` : 'Optional'} · Max {group.maxSelection}
                        </span>
                      </div>
                      {group.options.map((option, optionIndex) => (
                        <div
                          key={`${option.name}-${optionIndex}`}
                          style={{
                            display: 'flex',
                            justifyContent: 'space-between',
                            gap: 8,
                            fontSize: 12,
                            padding: '4px 0',
                            color: option.isAvailable === false ? 'var(--text-muted)' : 'var(--text-secondary)',
                          }}
                        >
                          <span>{option.name || 'Unnamed option'}{option.isAvailable === false && ' · Unavailable'}</span>
                          <span>{Number(option.price) > 0 ? `+₱${Number(option.price).toLocaleString('en-PH')}` : 'Free'}</span>
                        </div>
                      ))}
                    </div>
                  ))}
                </div>
              )}
            </section>
          )}
        </form>
      </Modal>

      <Modal
        open={copyModalOpen}
        onClose={() => !copySaving && setCopyModalOpen(false)}
        title="Copy Menu from Main Branch"
        size="md"
        footer={(
          <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 10, width: '100%' }}>
            <Button variant="ghost" onClick={() => setCopyModalOpen(false)} disabled={copySaving}>Cancel</Button>
            <Button variant="primary" onClick={handleConfirmCopyFromMain} loading={copySaving} disabled={copySelectedIds.length === 0}>
              Copy Selected ({copySelectedIds.length})
            </Button>
          </div>
        )}
      >
        {copyLoading ? (
          <p style={{ color: 'var(--text-muted)' }}>Loading main branch menu...</p>
        ) : mainBranchItems.length === 0 ? (
          <p style={{ color: 'var(--text-muted)' }}>Your main branch has no menu items yet.</p>
        ) : (
          <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
              <span style={{ fontSize: 13, color: 'var(--text-secondary)' }}>Select items to include in this branch:</span>
              <button
                type="button"
                onClick={() => {
                  const allIds = mainBranchItems.map((i) => i.id);
                  setCopySelectedIds(copySelectedIds.length === allIds.length ? [] : allIds);
                }}
                style={{ background: 'none', border: 'none', color: 'var(--accent, #f36b2b)', fontSize: 12, fontWeight: 600, cursor: 'pointer' }}
              >
                {copySelectedIds.length === mainBranchItems.length ? 'Unselect All' : 'Select All'}
              </button>
            </div>
            <div style={{ maxHeight: 320, overflowY: 'auto', display: 'grid', gap: 8 }}>
              {mainBranchItems.map((item) => {
                const checked = copySelectedIds.includes(item.id);
                return (
                  <label
                    key={item.id}
                    style={{
                      display: 'flex',
                      alignItems: 'center',
                      justifyContent: 'space-between',
                      gap: 10,
                      padding: '8px 12px',
                      borderRadius: 8,
                      border: '1px solid var(--border-primary)',
                      cursor: 'pointer',
                    }}
                  >
                    <span style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                      <input
                        type="checkbox"
                        checked={checked}
                        onChange={(e) => {
                          if (e.target.checked) {
                            setCopySelectedIds((prev) => [...prev, item.id]);
                          } else {
                            setCopySelectedIds((prev) => prev.filter((id) => id !== item.id));
                          }
                        }}
                      />
                      <span>
                        <strong>{item.name}</strong>
                        <span style={{ display: 'block', fontSize: 12, color: 'var(--text-muted)' }}>{item.category}</span>
                      </span>
                    </span>
                    <span style={{ fontWeight: 600, fontSize: 13 }}>₱{Number(item.price).toLocaleString('en-PH')}</span>
                  </label>
                );
              })}
            </div>
          </div>
        )}
      </Modal>
      <Modal open={Boolean(deleteCategory)} onClose={() => setDeleteCategory(null)} title="Remove menu category" size="sm" footer={
        <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 8, width: '100%' }}>
          <Button variant="ghost" onClick={() => setDeleteCategory(null)}>Cancel</Button>
          <Button variant="danger" onClick={confirmDeleteCategory}>Remove category</Button>
        </div>
      }>
        <p>Remove “{deleteCategory?.name}” from the menu?</p>
        {menuItems.some((item) => item.category === deleteCategory?.name) && (
          <Field label="Move its menu items to">
            <select value={replacementCategoryId} onChange={(event) => setReplacementCategoryId(event.target.value)} style={CONTROL_STYLE}>
              {categories.filter((category) => category.id !== deleteCategory?.id).map((category) => <option key={category.id} value={category.id}>{category.name}</option>)}
            </select>
          </Field>
        )}
      </Modal>
      <WarningDialog
        open={Boolean(warning)}
        title="Menu Warning"
        message={warning}
        onClose={() => setWarning('')}
      />
      <BulkAddCategoriesModal
        open={bulkCategoriesOpen}
        onClose={() => setBulkCategoriesOpen(false)}
        existingCategories={categories}
        onSaveAll={async (categoryPayload) => {
          const created = await ownerService.bulkCreateMenuCategories(selectedRestaurantId, categoryPayload);
          if (Array.isArray(created) && created.length > 0) {
            setCategories((prev) => [
              ...prev,
              ...created.map((cat) => ({
                id: cat.id,
                name: cat.name,
                description: cat.description,
                visible: cat.is_active !== false,
                sortOrder: cat.sort_order ?? 0,
                itemsCount: cat.items_count ?? 0,
                publish_state: cat.publish_state || (cat.is_published ? 'published' : 'new'),
                is_published: Boolean(cat.is_published),
                published: cat.published || null,
              })),
            ]);
          }
          ownerService.getMenuPublishStatus(selectedRestaurantId).then(setPublishStatus).catch(() => {});
        }}
      />
      <BulkAddItemsModal
        open={bulkItemsOpen}
        onClose={() => setBulkItemsOpen(false)}
        categories={categories}
        onSaveAll={async (menuCategoryId, rows) => {
          const res = await ownerService.bulkCreateMenuItems(selectedRestaurantId, menuCategoryId, rows);
          const createdItems = Array.isArray(res?.items) ? res.items : [];
          if (createdItems.length > 0) {
            setMenuItems((prev) => [
              ...prev,
              ...createdItems.map((item) =>
                normalizeMenuItem({
                  ...item,
                  photo: item.photo_url ? { id: `item-${item.id}`, src: item.photo_url } : null,
                }),
              ),
            ]);
          }
          ownerService.getMenuPublishStatus(selectedRestaurantId).then(setPublishStatus).catch(() => {});
          return res;
        }}
      />
      </div>
    </OwnerLayout>
  );
}
