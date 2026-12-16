import { useState, useEffect, useCallback, useMemo } from 'react';
import OwnerLayout from '../../../layouts/OwnerLayout';
import { ownerService } from '../../../services/ownerService';
import Button from '../../../components/common/Button';
import Badge from '../../../components/common/Badge';
import Modal from '../../../components/common/Modal';
import { StateView } from '../../../components/feedback';
import {
  CalendarIcon,
  CheckCircleIcon,
  MapPinIcon,
  TableIcon,
  UsersIcon,
  UtensilsIcon,
} from '../../../components/common/ReservationIcons';
import { useRestaurantAccess } from '../access/useRestaurantAccess';
import './OwnerTablesPage.css';

const DEFAULT_AREA_SUGGESTIONS = [
  'Indoor',
  'Outdoor',
  'Patio',
  'VIP',
  'Terrace',
  'Balcony',
  'Bar',
  'Private Room',
  'General Dining Area',
];

const CUSTOM_AREA_OPTION = '__custom__';

const AREA_PREFIX_MAP = {
  indoor: 'IN',
  'indoor dining': 'IN',
  'main dining': 'MD',
  outdoor: 'OUT',
  'outdoor seating': 'OUT',
  patio: 'PAT',
  vip: 'VIP',
  'vip room': 'VIP',
  'vip lounge': 'VIP',
  terrace: 'TER',
  balcony: 'BAL',
  bar: 'BAR',
  'bar counter': 'BAR',
  garden: 'GDN',
  'second floor': '2F',
  '2nd floor': '2F',
  mezzanine: 'MEZ',
  'private room': 'PRV',
};

function resolveTableCodePrefix(diningArea) {
  const normalized = String(diningArea || '').trim().toLowerCase();
  if (!normalized || normalized === 'general' || normalized === 'general dining area') {
    return 'T';
  }
  if (AREA_PREFIX_MAP[normalized]) {
    return AREA_PREFIX_MAP[normalized];
  }
  const words = normalized.split(/[^a-z0-9]+/i).filter(Boolean);
  if (words.length >= 2) {
    const initials = words.slice(0, 3).map((w) => w[0].toUpperCase()).join('');
    return initials || 'T';
  }
  const alnum = normalized.replace(/[^a-z0-9]/gi, '').toUpperCase();
  return alnum ? alnum.slice(0, 3) : 'T';
}

function generateNextTableCode(diningArea, existingTables = []) {
  const prefix = resolveTableCodePrefix(diningArea);
  const existingLower = new Set();
  const escaped = prefix.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  const pattern = new RegExp(`^${escaped}-(\\d+)$`, 'i');
  let maxNum = 0;

  existingTables.forEach((t) => {
    const name = String(t?.tableName || t?.table_name || '').trim();
    if (!name) return;
    existingLower.add(name.toLowerCase());
    const match = name.match(pattern);
    if (match) {
      const num = parseInt(match[1], 10);
      if (num > maxNum) maxNum = num;
    }
  });

  let nextNum = maxNum + 1;
  let candidate = `${prefix}-${String(nextNum).padStart(2, '0')}`;
  while (existingLower.has(candidate.toLowerCase())) {
    nextNum += 1;
    candidate = `${prefix}-${String(nextNum).padStart(2, '0')}`;
  }
  return candidate;
}

const STATUS_BADGE_MAP = {
  available: { variant: 'success', label: 'Available' },
  reserved: { variant: 'warning', label: 'Reserved' },
  occupied: { variant: 'primary', label: 'Occupied' },
  archived: { variant: 'default', label: 'Archived' },
};

function getManilaTodayKey() {
  try {
    const formatter = new Intl.DateTimeFormat('en-CA', {
      timeZone: 'Asia/Manila',
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
    });
    return formatter.format(new Date());
  } catch {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    const d = String(now.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
  }
}

function formatManilaTime(isoString) {
  if (!isoString) return '';
  try {
    const date = new Date(isoString);
    if (Number.isNaN(date.getTime())) return isoString;
    return date.toLocaleTimeString('en-PH', {
      timeZone: 'Asia/Manila',
      hour: 'numeric',
      minute: '2-digit',
      hour12: true,
    });
  } catch {
    return isoString;
  }
}

function extractFieldErrors(apiError) {
  const rawErrors = apiError?.errors || apiError?.data?.errors;
  if (!rawErrors || typeof rawErrors !== 'object') return {};

  const mapped = {};
  for (const [key, messages] of Object.entries(rawErrors)) {
    const firstMsg = Array.isArray(messages) ? messages[0] : String(messages || '');
    if (firstMsg) {
      mapped[key] = firstMsg;
    }
  }
  return mapped;
}

export default function OwnerTablesPage({ embedded = false } = {}) {
  const access = useRestaurantAccess();
  const { selectedRestaurantId } = access;

  const canAddTable = access.canAccess(['tables.add']);
  const canEditTable = access.canAccess(['tables.edit']);
  const canManageAvailability = access.canAccess(['tables.manageAvailability']);

  const todayKey = useMemo(() => getManilaTodayKey(), []);

  // Filters
  const [searchInput, setSearchInput] = useState('');
  const [debouncedSearch, setDebouncedSearch] = useState('');
  const [selectedArea, setSelectedArea] = useState('all');
  const [statusFilter, setStatusFilter] = useState('all');
  const [selectedDate, setSelectedDate] = useState(todayKey);

  // Data state
  const [tables, setTables] = useState([]);
  const [summary, setSummary] = useState({
    totalTables: 0,
    activeTables: 0,
    archivedTables: 0,
    totalSeats: 0,
    availableNow: 0,
    reservedCount: 0,
    occupiedCount: 0,
  });
  const [diningAreas, setDiningAreas] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [bannerMessage, setBannerMessage] = useState(null);

  // Add / Edit modal state
  const [formModalOpen, setFormModalOpen] = useState(false);
  const [editingTable, setEditingTable] = useState(null);
  const [isCustomArea, setIsCustomArea] = useState(false);
  const [isCustomCode, setIsCustomCode] = useState(false);
  const [formValues, setFormValues] = useState({
    table_name: '',
    seating_capacity: '4',
    min_party_size: '1',
    dining_area: '',
    description: '',
  });
  const [fieldErrors, setFieldErrors] = useState({});
  const [formConflictError, setFormConflictError] = useState('');
  const [saving, setSaving] = useState(false);

  // Archive dialog state
  const [archiveTarget, setArchiveTarget] = useState(null);
  const [archiveConflictError, setArchiveConflictError] = useState('');
  const [archiving, setArchiving] = useState(false);
  const [reactivatingId, setReactivatingId] = useState(null);

  // Debounce search input
  useEffect(() => {
    const timer = setTimeout(() => {
      setDebouncedSearch(searchInput.trim());
    }, 280);
    return () => clearTimeout(timer);
  }, [searchInput]);

  const loadTables = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const result = await ownerService.getTables(selectedRestaurantId, selectedDate, {
        search: debouncedSearch,
        dining_area: selectedArea !== 'all' ? selectedArea : '',
        status: statusFilter,
        date: selectedDate,
      });

      setTables(Array.isArray(result?.items) ? result.items : []);
      if (result?.summary) {
        setSummary(result.summary);
      }
      setDiningAreas(Array.isArray(result?.diningAreas) ? result.diningAreas : []);
    } catch (err) {
      setError(err?.message || 'Unable to load restaurant tables.');
    } finally {
      setLoading(false);
    }
  }, [selectedRestaurantId, selectedDate, debouncedSearch, selectedArea, statusFilter]);

  const [combinations, setCombinations] = useState([]);
  const [combName, setCombName] = useState('');
  const [combSelectedIds, setCombSelectedIds] = useState([]);
  const [combBusy, setCombBusy] = useState(false);
  const [combError, setCombError] = useState('');

  const loadCombinations = useCallback(async () => {
    try {
      const list = await ownerService.getTableCombinations(selectedRestaurantId);
      setCombinations(Array.isArray(list) ? list : []);
    } catch {
      // Non-fatal
    }
  }, [selectedRestaurantId]);

  useEffect(() => {
    loadTables();
    loadCombinations();
  }, [loadTables, loadCombinations]);

  const activeTablesForCombo = useMemo(
    () => (Array.isArray(tables) ? tables.filter((t) => t.isActive !== false) : []),
    [tables],
  );

  const selectedComboCapacity = useMemo(
    () =>
      activeTablesForCombo
        .filter((t) => combSelectedIds.includes(Number(t.id ?? t.tableId)))
        .reduce((sum, t) => sum + Number(t.capacity ?? t.seatingCapacity ?? 0), 0),
    [activeTablesForCombo, combSelectedIds],
  );

  const handleCreateCombination = async (e) => {
    e.preventDefault();
    if (combSelectedIds.length < 2 || combBusy) return;
    setCombBusy(true);
    setCombError('');
    try {
      await ownerService.createTableCombination(selectedRestaurantId, {
        combinationName: combName,
        tableIds: combSelectedIds,
        isActive: true,
      });
      setCombName('');
      setCombSelectedIds([]);
      await loadCombinations();
    } catch (err) {
      setCombError(err?.message || 'Unable to save table combination.');
    } finally {
      setCombBusy(false);
    }
  };

  const handleToggleCombination = async (comb) => {
    if (combBusy) return;
    setCombBusy(true);
    setCombError('');
    try {
      await ownerService.updateTableCombination(selectedRestaurantId, comb.combination_id, {
        isActive: !comb.configured_active,
      });
      await loadCombinations();
    } catch (err) {
      setCombError(err?.message || 'Unable to update table combination.');
    } finally {
      setCombBusy(false);
    }
  };

  const handleDeleteCombination = async (combId) => {
    if (combBusy) return;
    setCombBusy(true);
    setCombError('');
    try {
      await ownerService.deleteTableCombination(selectedRestaurantId, combId);
      await loadCombinations();
    } catch (err) {
      setCombError(err?.message || 'Unable to delete table combination.');
    } finally {
      setCombBusy(false);
    }
  };

  const areaSuggestions = useMemo(() => {
    const merged = new Set([...diningAreas, ...DEFAULT_AREA_SUGGESTIONS]);
    return Array.from(merged).filter(Boolean);
  }, [diningAreas]);

  const hasActiveFilters =
    debouncedSearch !== '' || selectedArea !== 'all' || statusFilter !== 'all';

  function handleResetFilters() {
    setSearchInput('');
    setDebouncedSearch('');
    setSelectedArea('all');
    setStatusFilter('all');
    setSelectedDate(todayKey);
  }

  function openAddModal() {
    const initialArea = selectedArea !== 'all' ? selectedArea : 'Indoor';
    const isKnown = areaSuggestions.includes(initialArea);
    setEditingTable(null);
    setIsCustomArea(!isKnown && initialArea !== '');
    setIsCustomCode(false);
    setFormValues({
      table_name: generateNextTableCode(initialArea, tables),
      seating_capacity: '4',
      min_party_size: '1',
      dining_area: initialArea,
      description: '',
    });
    setFieldErrors({});
    setFormConflictError('');
    setFormModalOpen(true);
  }

  function openEditModal(table) {
    const existingArea = table.diningArea || '';
    const isKnown = existingArea === '' || areaSuggestions.includes(existingArea);
    setEditingTable(table);
    setIsCustomArea(!isKnown);
    setIsCustomCode(false);
    setFormValues({
      table_name: table.tableName || '',
      seating_capacity: String(table.capacity ?? 4),
      min_party_size: String(table.minPartySize ?? 1),
      dining_area: existingArea,
      description: table.description || '',
    });
    setFieldErrors({});
    setFormConflictError('');
    setFormModalOpen(true);
  }

  function closeFormModal() {
    if (saving) return;
    setFormModalOpen(false);
    setEditingTable(null);
    setFieldErrors({});
    setFormConflictError('');
  }

  function validateForm() {
    const nextErrors = {};
    const trimmedName = String(formValues.table_name || '').trim();
    const capacity = Number(formValues.seating_capacity);
    const minParty =
      formValues.min_party_size === '' || formValues.min_party_size === null
        ? 1
        : Number(formValues.min_party_size);
    const trimmedArea = String(formValues.dining_area || '').trim();
    const trimmedDesc = String(formValues.description || '').trim();

    if (!editingTable && !trimmedArea) {
      nextErrors.dining_area = 'Please select or enter a dining area first.';
    } else if (trimmedArea.length > 100) {
      nextErrors.dining_area = 'Dining area must not exceed 100 characters.';
    }

    if ((editingTable || isCustomCode) && !trimmedName) {
      nextErrors.table_name = 'Table name is required.';
    } else if (trimmedName.length > 50) {
      nextErrors.table_name = 'Table name must not exceed 50 characters.';
    }

    if (!Number.isInteger(capacity) || capacity < 1 || capacity > 100) {
      nextErrors.seating_capacity = 'Seating capacity must be a whole number between 1 and 100.';
    }

    if (!Number.isInteger(minParty) || minParty < 1) {
      nextErrors.min_party_size = 'Minimum party size must be at least 1.';
    } else if (Number.isInteger(capacity) && minParty > capacity) {
      nextErrors.min_party_size = `Minimum party size cannot exceed seating capacity (${capacity}).`;
    }

    if (trimmedDesc.length > 255) {
      nextErrors.description = 'Description must not exceed 255 characters.';
    }

    setFieldErrors(nextErrors);
    return Object.keys(nextErrors).length === 0;
  }

  async function handleFormSubmit(e) {
    e.preventDefault();
    setFormConflictError('');
    if (!validateForm()) return;

    setSaving(true);
    try {
      const payload = {
        table_name: editingTable || isCustomCode ? String(formValues.table_name || '').trim() : null,
        seating_capacity: Number(formValues.seating_capacity),
        min_party_size:
          formValues.min_party_size === '' || formValues.min_party_size === null
            ? 1
            : Number(formValues.min_party_size),
        dining_area: String(formValues.dining_area || '').trim() || null,
        description: String(formValues.description || '').trim() || null,
      };

      if (editingTable) {
        await ownerService.updateTable(selectedRestaurantId, editingTable.id, payload);
        setBannerMessage({
          type: 'success',
          text: `Table "${payload.table_name}" updated.`,
        });
      } else {
        const created = await ownerService.addTable(selectedRestaurantId, payload);
        const createdCode = created?.tableName || created?.table_name || formValues.table_name;
        setBannerMessage({
          type: 'success',
          text: `Table "${createdCode}" added to your floor plan.`,
        });
      }

      setFormModalOpen(false);
      setEditingTable(null);
      await loadTables();
    } catch (err) {
      const mapped = extractFieldErrors(err);
      if (Object.keys(mapped).length > 0) {
        setFieldErrors(mapped);
      } else if (err?.status === 409) {
        setFormConflictError(err.message || 'This change conflicts with upcoming reservations.');
      } else {
        setFormConflictError(err?.message || 'Unable to save table.');
      }
    } finally {
      setSaving(false);
    }
  }

  function openArchiveDialog(table) {
    setArchiveTarget(table);
    setArchiveConflictError('');
  }

  function closeArchiveDialog() {
    if (archiving) return;
    setArchiveTarget(null);
    setArchiveConflictError('');
  }

  async function handleConfirmArchive() {
    if (!archiveTarget) return;
    setArchiving(true);
    setArchiveConflictError('');
    try {
      await ownerService.archiveTable(selectedRestaurantId, archiveTarget.id);
      setBannerMessage({
        type: 'success',
        text: `Table "${archiveTarget.tableName}" archived.`,
      });
      setArchiveTarget(null);
      await loadTables();
    } catch (err) {
      setArchiveConflictError(
        err?.message || 'Unable to archive table because it has upcoming reservations.',
      );
    } finally {
      setArchiving(false);
    }
  }

  async function handleReactivateTable(table) {
    setReactivatingId(table.id);
    setBannerMessage(null);
    try {
      await ownerService.reactivateTable(selectedRestaurantId, table.id);
      setBannerMessage({
        type: 'success',
        text: `Table "${table.tableName}" reactivated and ready for reservations.`,
      });
      await loadTables();
    } catch (err) {
      setBannerMessage({
        type: 'error',
        text: err?.message || 'Unable to reactivate table.',
      });
    } finally {
      setReactivatingId(null);
    }
  }

  const pageContent = (
    <div className="owner-tables-page">
        {/* Header */}
        <header className="owner-tables__header">
          <div className="owner-tables__header-left">
            <span className="owner-tables__badge">Floor Plan &amp; Seating</span>
            <h1 className="owner-tables__title">Tables &amp; Dining Areas</h1>
            <p className="owner-tables__desc">
              Manage floor capacity, party-size rules, dining areas, and live table availability.
            </p>
          </div>
          <div className="owner-tables__header-actions">
            {canAddTable && (
              <Button variant="primary" onClick={openAddModal}>
                + Add Table
              </Button>
            )}
          </div>
        </header>

        {/* Feedback Banner */}
        {bannerMessage && (
          <div
            role="status"
            style={{
              display: 'flex',
              justifyContent: 'space-between',
              alignItems: 'center',
              gap: 12,
              padding: '12px 16px',
              borderRadius: 'var(--radius-md, 10px)',
              background:
                bannerMessage.type === 'error'
                  ? 'rgba(220, 38, 38, 0.08)'
                  : 'rgba(16, 185, 129, 0.1)',
              border:
                bannerMessage.type === 'error'
                  ? '1px solid rgba(220, 38, 38, 0.25)'
                  : '1px solid rgba(16, 185, 129, 0.25)',
              color: bannerMessage.type === 'error' ? '#b91c1c' : '#065f46',
              fontSize: 13,
              fontWeight: 600,
            }}
          >
            <span>{bannerMessage.text}</span>
            <button
              type="button"
              onClick={() => setBannerMessage(null)}
              style={{
                background: 'none',
                border: 'none',
                color: 'inherit',
                cursor: 'pointer',
                fontWeight: 700,
                fontSize: 12,
              }}
            >
              Dismiss
            </button>
          </div>
        )}

        {/* 5 Summary Stat Cards */}
        <section className="owner-tables-stats" aria-label="Table summary statistics">
          <div className="owner-tables-stat-card">
            <div className="owner-tables-stat-icon" aria-hidden="true"><TableIcon size={18} /></div>
            <div className="owner-tables-stat-info">
              <span className="owner-tables-stat-value">{summary.totalTables}</span>
              <span className="owner-tables-stat-label">
                Total Tables ({summary.activeTables} active)
              </span>
            </div>
          </div>

          <div className="owner-tables-stat-card">
            <div className="owner-tables-stat-icon" aria-hidden="true"><UsersIcon size={18} /></div>
            <div className="owner-tables-stat-info">
              <span className="owner-tables-stat-value">{summary.totalSeats}</span>
              <span className="owner-tables-stat-label">Total Active Seats</span>
            </div>
          </div>

          <div className="owner-tables-stat-card">
            <div className="owner-tables-stat-icon" aria-hidden="true"><CheckCircleIcon size={18} /></div>
            <div className="owner-tables-stat-info">
              <span className="owner-tables-stat-value">{summary.availableNow}</span>
              <span className="owner-tables-stat-label">Available Now</span>
            </div>
          </div>

          <div className="owner-tables-stat-card">
            <div className="owner-tables-stat-icon" aria-hidden="true"><CalendarIcon size={18} /></div>
            <div className="owner-tables-stat-info">
              <span className="owner-tables-stat-value">{summary.reservedCount}</span>
              <span className="owner-tables-stat-label">Reserved ({selectedDate})</span>
            </div>
          </div>

          <div className="owner-tables-stat-card">
            <div className="owner-tables-stat-icon" aria-hidden="true"><UtensilsIcon size={18} /></div>
            <div className="owner-tables-stat-info">
              <span className="owner-tables-stat-value">{summary.occupiedCount}</span>
              <span className="owner-tables-stat-label">Occupied Right Now</span>
            </div>
          </div>
        </section>

        {/* Dining Area Filter Chips */}
        {diningAreas.length > 0 && (
          <section className="owner-dining-areas" aria-label="Dining areas">
            <div className="owner-dining-areas__header">
              <div>
                <h2 className="owner-dining-areas__title">Dining Areas</h2>
                <p className="owner-dining-areas__subtitle">
                  Filter tables by floor zone or seating section
                </p>
              </div>
            </div>
            <div className="owner-area-chips">
              <span
                className="owner-area-chip"
                style={
                  selectedArea === 'all'
                    ? { borderColor: 'var(--accent, #ea580c)', background: 'rgba(234, 88, 12, 0.08)' }
                    : undefined
                }
              >
                All Areas
                <button type="button" onClick={() => setSelectedArea('all')}>
                  {selectedArea === 'all' ? 'Active' : 'Select'}
                </button>
              </span>
              {diningAreas.map((area) => {
                const isSelected = selectedArea.toLowerCase() === area.toLowerCase();
                return (
                  <span
                    key={area}
                    className="owner-area-chip"
                    style={
                      isSelected
                        ? { borderColor: 'var(--accent, #ea580c)', background: 'rgba(234, 88, 12, 0.08)' }
                        : undefined
                    }
                  >
                    {area}
                    <button
                      type="button"
                      onClick={() => setSelectedArea(isSelected ? 'all' : area)}
                    >
                      {isSelected ? 'Clear' : 'Filter'}
                    </button>
                  </span>
                );
              })}
            </div>
          </section>
        )}

        {/* Toolbar */}
        <section className="owner-tables-toolbar" aria-label="Table filters">
          <div className="owner-toolbar-field" style={{ gridColumn: 'span 2' }}>
            <label htmlFor="owner-table-search">Search Tables</label>
            <input
              id="owner-table-search"
              type="search"
              placeholder="Search by table name, area, or description..."
              value={searchInput}
              onChange={(e) => setSearchInput(e.target.value)}
            />
          </div>

          <div className="owner-toolbar-field">
            <label htmlFor="owner-table-area-filter">Dining Area</label>
            <select
              id="owner-table-area-filter"
              value={selectedArea}
              onChange={(e) => setSelectedArea(e.target.value)}
            >
              <option value="all">All Dining Areas</option>
              {diningAreas.map((area) => (
                <option key={area} value={area}>
                  {area}
                </option>
              ))}
            </select>
          </div>

          <div className="owner-toolbar-field">
            <label htmlFor="owner-table-status-filter">Table State</label>
            <select
              id="owner-table-status-filter"
              value={statusFilter}
              onChange={(e) => setStatusFilter(e.target.value)}
            >
              <option value="all">All (Active &amp; Archived)</option>
              <option value="active">Active Only</option>
              <option value="archived">Archived Only</option>
            </select>
          </div>

          <div className="owner-toolbar-field" style={{ gridColumn: 'span 2' }}>
            <label htmlFor="owner-table-date-filter">Status Date (Asia/Manila)</label>
            <input
              id="owner-table-date-filter"
              type="date"
              value={selectedDate}
              onChange={(e) => setSelectedDate(e.target.value || todayKey)}
            />
          </div>

          <div className="owner-toolbar-field" style={{ justifyContent: 'flex-end' }}>
            <label>&nbsp;</label>
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={handleResetFilters}
              disabled={!hasActiveFilters && selectedDate === todayKey}
            >
              Reset Filters
            </Button>
          </div>
        </section>

        {/* Main Content States */}
        {loading ? (
          <StateView
            state="loading"
            title="Loading restaurant tables..."
            description="Fetching floor plan, seating capacities, and reservation schedule."
          />
        ) : error ? (
          <StateView
            state="error"
            title="Could not load restaurant tables"
            description={error}
            onRetry={loadTables}
          />
        ) : summary.totalTables === 0 ? (
          <StateView
            state="empty"
            title="No tables yet — add your first table"
            description="Configure your dining areas and table capacities so customers can book reservations and staff can assign seating."
            action={
              canAddTable ? (
                <Button variant="primary" onClick={openAddModal}>
                  + Add Your First Table
                </Button>
              ) : null
            }
          />
        ) : tables.length === 0 ? (
          <StateView
            state="empty"
            title="No tables match your current filters"
            description="Try clearing your search query or switching the dining area and status filters."
            action={
              <Button variant="outline" onClick={handleResetFilters}>
                Clear All Filters
              </Button>
            }
          />
        ) : (
          <div className="owner-tables-grid">
            {tables.map((table) => {
              const badgeInfo = STATUS_BADGE_MAP[table.status] || STATUS_BADGE_MAP.available;
              const nextRes = table.nextReservation;

              return (
                <article
                  key={table.id}
                  className={`owner-table-card${!table.isActive ? ' owner-table-card--inactive' : ''}`}
                >
                  <div className="owner-table-card__top">
                    <div className="owner-table-card__identity">
                      <span className="owner-table-number-badge">{table.tableName}</span>
                      <div className="owner-table-card__titles">
                        <h3 className="owner-table-card__name">{table.tableName}</h3>
                        <span className="owner-table-card__area-type">
                          {table.diningArea || 'General Dining Area'}
                        </span>
                      </div>
                    </div>

                    <Badge variant={badgeInfo.variant} size="sm" dot>
                      {badgeInfo.label}
                    </Badge>
                  </div>

                  <div className="owner-table-chips">
                    <span className="owner-table-chip owner-table-chip--capacity">
                      <UsersIcon size={14} /> Capacity: {table.capacity} {table.capacity === 1 ? 'seat' : 'seats'}
                    </span>
                    <span className="owner-table-chip owner-table-chip--type">
                      Min party: {table.minPartySize} {table.minPartySize === 1 ? 'guest' : 'guests'}
                    </span>
                    {table.diningArea && (
                      <span className="owner-table-chip"><MapPinIcon size={13} /> {table.diningArea}</span>
                    )}
                  </div>

                  {table.description && (
                    <p className="owner-table-card__desc">{table.description}</p>
                  )}

                  <div className="owner-table-card__schedule-preview">
                    {nextRes ? (
                      <div>
                        <strong>Next on {selectedDate}:</strong>{' '}
                        {formatManilaTime(nextRes.reservationStart)} · {nextRes.numberOfGuests}{' '}
                        {nextRes.numberOfGuests === 1 ? 'guest' : 'guests'} (
                        {nextRes.reservationReference || `#${nextRes.reservationId}`})
                      </div>
                    ) : (
                      <span>No bookings on {selectedDate}</span>
                    )}
                    <span style={{ fontWeight: 700 }}>
                      {table.upcomingReservationsCount} upcoming
                    </span>
                  </div>

                  {(canEditTable || canManageAvailability) && (
                    <div className="owner-table-card__actions">
                      {canEditTable && (
                        <Button
                          type="button"
                          variant="outline"
                          size="sm"
                          onClick={() => openEditModal(table)}
                        >
                          Edit
                        </Button>
                      )}

                      {canManageAvailability && table.isActive && (
                        <Button
                          type="button"
                          variant="ghost"
                          size="sm"
                          onClick={() => openArchiveDialog(table)}
                        >
                          Archive
                        </Button>
                      )}

                      {canManageAvailability && !table.isActive && (
                        <Button
                          type="button"
                          variant="secondary"
                          size="sm"
                          disabled={reactivatingId === table.id}
                          onClick={() => handleReactivateTable(table)}
                        >
                          {reactivatingId === table.id ? 'Reactivating...' : 'Reactivate'}
                        </Button>
                      )}
                    </div>
                  )}
                </article>
              );
            })}
          </div>
        )}

        {/* Compatible Table Combinations hidden in simplified SALO flow */}
        {Boolean(import.meta.env.VITE_ENABLE_TABLE_COMBINATIONS === 'true') && (
        <section
          aria-label="Table Combinations"
          style={{
            marginTop: '24px',
            padding: '16px',
            borderRadius: '12px',
            border: '1px solid var(--border-primary)',
            background: 'var(--surface-primary)',
          }}
        >
          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: '8px', marginBottom: '12px' }}>
            <div>
              <h2 style={{ margin: 0, fontSize: '16px', fontWeight: 700, color: 'var(--text-primary)' }}>
                Compatible Table Combinations
              </h2>
              <p style={{ margin: '2px 0 0', fontSize: '12px', color: 'var(--text-secondary)' }}>
                Join physical tables that can be combined for larger reservation parties.
              </p>
            </div>
            <Badge variant="info" size="sm">
              {combinations.length} configured
            </Badge>
          </div>

          {combError && (
            <p role="alert" style={{ margin: '0 0 10px', color: '#b91c1c', fontSize: '12px', fontWeight: 600 }}>
              {combError}
            </p>
          )}

          {canEditTable && activeTablesForCombo.length >= 2 && (
            <form onSubmit={handleCreateCombination} style={{ marginBottom: '14px', padding: '12px', borderRadius: '10px', background: 'var(--surface-secondary)', border: '1px solid var(--border-secondary)' }}>
              <div style={{ display: 'flex', gap: '10px', flexWrap: 'wrap', alignItems: 'center', marginBottom: '10px' }}>
                <input
                  type="text"
                  maxLength={120}
                  placeholder="Optional label (e.g. Patio Join T1+T2)"
                  value={combName}
                  onChange={(e) => setCombName(e.target.value)}
                  disabled={combBusy}
                  style={{ flex: '1 1 220px', padding: '8px 10px', borderRadius: '8px', border: '1px solid var(--border-primary)', fontSize: '13px' }}
                />
                <span style={{ fontSize: '12px', fontWeight: 700, color: 'var(--text-primary)' }}>
                  Combined Capacity: {selectedComboCapacity} guests
                </span>
                <Button type="submit" variant="primary" size="sm" disabled={combBusy || combSelectedIds.length < 2}>
                  {combBusy ? 'Saving...' : 'Add Combination'}
                </Button>
              </div>
              <div style={{ display: 'flex', flexWrap: 'wrap', gap: '8px' }}>
                {activeTablesForCombo.map((t) => {
                  const tid = Number(t.id ?? t.tableId);
                  const checked = combSelectedIds.includes(tid);
                  return (
                    <label
                      key={tid}
                      style={{
                        display: 'inline-flex',
                        alignItems: 'center',
                        gap: '6px',
                        padding: '6px 10px',
                        borderRadius: '8px',
                        border: checked ? '1px solid var(--accent)' : '1px solid var(--border-primary)',
                        background: checked ? 'var(--surface-primary)' : 'transparent',
                        fontSize: '12px',
                        cursor: 'pointer',
                      }}
                    >
                      <input
                        type="checkbox"
                        checked={checked}
                        disabled={combBusy}
                        onChange={() =>
                          setCombSelectedIds((prev) =>
                            prev.includes(tid) ? prev.filter((id) => id !== tid) : [...prev, tid]
                          )
                        }
                      />
                      <span>
                        {t.tableName} ({t.capacity ?? t.seatingCapacity} seats)
                      </span>
                    </label>
                  );
                })}
              </div>
            </form>
          )}

          {combinations.length === 0 ? (
            <p style={{ margin: 0, fontSize: '13px', color: 'var(--text-muted)' }}>
              No table combinations configured yet.
            </p>
          ) : (
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))', gap: '10px' }}>
              {combinations.map((comb) => (
                <div
                  key={comb.combination_id}
                  style={{
                    padding: '10px 12px',
                    borderRadius: '10px',
                    border: '1px solid var(--border-secondary)',
                    background: 'var(--surface-secondary)',
                    display: 'flex',
                    flexDirection: 'column',
                    gap: '6px',
                  }}
                >
                  <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: '8px' }}>
                    <strong style={{ fontSize: '13px', color: 'var(--text-primary)' }}>
                      {comb.combination_name}
                    </strong>
                    <Badge variant={comb.is_active ? 'success' : 'default'} size="sm">
                      {comb.is_active ? 'Active' : 'Inactive'}
                    </Badge>
                  </div>
                  <div style={{ fontSize: '12px', color: 'var(--text-secondary)' }}>
                    Tables: {(comb.tables || []).map((t) => `${t.table_name} (${t.seating_capacity})`).join(' + ')}
                  </div>
                  <div style={{ fontSize: '12px', fontWeight: 700, color: 'var(--accent)' }}>
                    Combined Capacity: {comb.combined_capacity} guests
                  </div>
                  {canEditTable && (
                    <div style={{ display: 'flex', gap: '8px', marginTop: '4px' }}>
                      <Button variant="ghost" size="sm" onClick={() => handleToggleCombination(comb)} disabled={combBusy}>
                        {comb.configured_active ? 'Disable' : 'Enable'}
                      </Button>
                      <Button variant="ghost" size="sm" onClick={() => handleDeleteCombination(comb.combination_id)} disabled={combBusy}>
                        Remove
                      </Button>
                    </div>
                  )}
                </div>
              ))}
            </div>
          )}
        </section>
        )}

        {/* Add / Edit Table Modal */}
        <Modal
          open={formModalOpen}
          onClose={closeFormModal}
          title={editingTable ? `Edit Table ${editingTable.tableName}` : 'Add Restaurant Table'}
          size="md"
        >
          <form className="owner-table-form" onSubmit={handleFormSubmit} noValidate>
            {formConflictError && (
              <div className="owner-conflict-alert" role="alert">
                <div>
                  <strong>Unable to Save Table Changes</strong>
                  <span>{formConflictError}</span>
                </div>
              </div>
            )}

            <div className="owner-form-row">
              <div className="owner-form-group">
                <label htmlFor="dining_area_select">
                  Dining Area / Section {!editingTable && <span className="req">*</span>}
                </label>
                <select
                  id="dining_area_select"
                  className={fieldErrors.dining_area ? 'has-error' : ''}
                  value={isCustomArea ? CUSTOM_AREA_OPTION : (formValues.dining_area || '')}
                  onChange={(e) => {
                    const selected = e.target.value;
                    if (selected === CUSTOM_AREA_OPTION) {
                      setIsCustomArea(true);
                      setFormValues((prev) => ({
                        ...prev,
                        dining_area: '',
                        table_name: !editingTable && !isCustomCode ? generateNextTableCode('', tables) : prev.table_name,
                      }));
                    } else {
                      setIsCustomArea(false);
                      setFormValues((prev) => ({
                        ...prev,
                        dining_area: selected,
                        table_name: !editingTable && !isCustomCode ? generateNextTableCode(selected, tables) : prev.table_name,
                      }));
                    }
                    if (fieldErrors.dining_area) {
                      setFieldErrors((prev) => ({ ...prev, dining_area: '' }));
                    }
                  }}
                  disabled={saving}
                >
                  <option value="">Select dining area...</option>
                  {areaSuggestions.map((area) => (
                    <option key={area} value={area}>
                      {area}
                    </option>
                  ))}
                  <option value={CUSTOM_AREA_OPTION}>+ Custom area...</option>
                </select>
                {isCustomArea && (
                  <input
                    id="dining_area_input"
                    type="text"
                    maxLength={100}
                    placeholder="Enter custom dining area (e.g. Roof Deck)"
                    style={{ marginTop: '8px' }}
                    className={fieldErrors.dining_area ? 'has-error' : ''}
                    value={formValues.dining_area}
                    onChange={(e) => {
                      const nextArea = e.target.value;
                      setFormValues((prev) => ({
                        ...prev,
                        dining_area: nextArea,
                        table_name: !editingTable && !isCustomCode ? generateNextTableCode(nextArea, tables) : prev.table_name,
                      }));
                      if (fieldErrors.dining_area) {
                        setFieldErrors((prev) => ({ ...prev, dining_area: '' }));
                      }
                    }}
                    disabled={saving}
                  />
                )}
                {fieldErrors.dining_area ? (
                  <span className="owner-field-error">{fieldErrors.dining_area}</span>
                ) : (
                  <span className="owner-field-hint">Choose the floor zone first to auto-generate the table code.</span>
                )}
              </div>

              <div className="owner-form-group">
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: '8px' }}>
                  <label htmlFor="table_name_input" style={{ margin: 0 }}>
                    Table Name / Code <span className="req">*</span>
                  </label>
                  <button
                    type="button"
                    className="owner-link-btn"
                    style={{ fontSize: '0.75rem', background: 'none', border: 'none', padding: 0, color: 'var(--salo-accent, #c85a17)', cursor: 'pointer', fontWeight: 600 }}
                    disabled={saving}
                    onClick={() => {
                      if (isCustomCode) {
                        setIsCustomCode(false);
                        if (!editingTable) {
                          setFormValues((prev) => ({
                            ...prev,
                            table_name: generateNextTableCode(prev.dining_area, tables),
                          }));
                        } else {
                          setFormValues((prev) => ({
                            ...prev,
                            table_name: editingTable.tableName || prev.table_name,
                          }));
                        }
                      } else {
                        setIsCustomCode(true);
                      }
                    }}
                  >
                    {isCustomCode ? (editingTable ? 'Keep original' : 'Use auto-generated') : 'Customize'}
                  </button>
                </div>
                <input
                  id="table_name_input"
                  type="text"
                  maxLength={50}
                  placeholder="Auto-generated (e.g. IN-01)"
                  className={fieldErrors.table_name ? 'has-error' : ''}
                  value={formValues.table_name}
                  readOnly={!isCustomCode}
                  disabled={saving || !isCustomCode}
                  onChange={(e) => {
                    setFormValues((prev) => ({ ...prev, table_name: e.target.value }));
                    if (fieldErrors.table_name) {
                      setFieldErrors((prev) => ({ ...prev, table_name: '' }));
                    }
                  }}
                />
                {fieldErrors.table_name ? (
                  <span className="owner-field-error">{fieldErrors.table_name}</span>
                ) : (
                  <span className="owner-field-hint">
                    {isCustomCode
                      ? 'Custom label up to 50 characters.'
                      : (editingTable ? 'Locked to existing table code. Click Customize to rename.' : 'Auto-generated from the selected dining area.')}
                  </span>
                )}
              </div>
            </div>

            <div className="owner-form-row">
              <div className="owner-form-group">
                <label htmlFor="seating_capacity_input">
                  Seating Capacity <span className="req">*</span>
                </label>
                <input
                  id="seating_capacity_input"
                  type="number"
                  min={1}
                  max={100}
                  className={fieldErrors.seating_capacity ? 'has-error' : ''}
                  value={formValues.seating_capacity}
                  onChange={(e) => {
                    setFormValues((prev) => ({ ...prev, seating_capacity: e.target.value }));
                    if (fieldErrors.seating_capacity) {
                      setFieldErrors((prev) => ({ ...prev, seating_capacity: '' }));
                    }
                  }}
                  disabled={saving}
                />
                {fieldErrors.seating_capacity ? (
                  <span className="owner-field-error">{fieldErrors.seating_capacity}</span>
                ) : (
                  <span className="owner-field-hint">Maximum guests this table can seat (1–100).</span>
                )}
              </div>

              <div className="owner-form-group">
                <label htmlFor="min_party_size_input">Minimum Party Size</label>
                <input
                  id="min_party_size_input"
                  type="number"
                  min={1}
                  max={100}
                  className={fieldErrors.min_party_size ? 'has-error' : ''}
                  value={formValues.min_party_size}
                  onChange={(e) => {
                    setFormValues((prev) => ({ ...prev, min_party_size: e.target.value }));
                    if (fieldErrors.min_party_size) {
                      setFieldErrors((prev) => ({ ...prev, min_party_size: '' }));
                    }
                  }}
                  disabled={saving}
                />
                {fieldErrors.min_party_size ? (
                  <span className="owner-field-error">{fieldErrors.min_party_size}</span>
                ) : (
                  <span className="owner-field-hint">
                    Smallest party allowed to book this table (1 to capacity).
                  </span>
                )}
              </div>
            </div>

            <div className="owner-form-group">
              <label htmlFor="table_description_input">Description / Notes</label>
              <textarea
                id="table_description_input"
                rows={3}
                maxLength={255}
                placeholder="Optional seating details (e.g. Near window, wheelchair accessible, quiet corner)..."
                value={formValues.description}
                onChange={(e) => {
                  setFormValues((prev) => ({ ...prev, description: e.target.value }));
                  if (fieldErrors.description) {
                    setFieldErrors((prev) => ({ ...prev, description: '' }));
                  }
                }}
                disabled={saving}
              />
              {fieldErrors.description ? (
                <span className="owner-field-error">{fieldErrors.description}</span>
              ) : (
                <span className="owner-field-hint">
                  {String(formValues.description || '').length}/255 characters
                </span>
              )}
            </div>

            <div className="owner-form-actions">
              <Button
                type="button"
                variant="ghost"
                onClick={closeFormModal}
                disabled={saving}
              >
                Cancel
              </Button>
              <Button type="submit" variant="primary" disabled={saving}>
                {saving
                  ? 'Saving...'
                  : editingTable
                    ? 'Save Changes'
                    : 'Create Table'}
              </Button>
            </div>
          </form>
        </Modal>

        {/* Archive Confirmation Modal */}
        <Modal
          open={Boolean(archiveTarget)}
          onClose={closeArchiveDialog}
          title={archiveTarget ? `Archive Table "${archiveTarget.tableName}"?` : 'Archive Table'}
          size="sm"
        >
          {archiveTarget && (
            <div className="owner-archive-dialog">
              <p style={{ margin: 0, fontSize: 13, color: 'var(--text-secondary)', lineHeight: 1.5 }}>
                Archived tables are removed from active availability and cannot accept new customer
                reservations. Historical reservations remain intact, and you can reactivate the table
                at any time.
              </p>

              {archiveConflictError && (
                <div className="owner-conflict-alert" role="alert">
                  <div>
                    <strong>Cannot Archive Table</strong>
                    <span>{archiveConflictError}</span>
                  </div>
                </div>
              )}

              <div className="owner-form-actions">
                <Button
                  type="button"
                  variant="ghost"
                  onClick={closeArchiveDialog}
                  disabled={archiving}
                >
                  Cancel
                </Button>
                <Button
                  type="button"
                  variant="primary"
                  onClick={handleConfirmArchive}
                  disabled={archiving}
                >
                  {archiving ? 'Archiving...' : 'Confirm Archive'}
                </Button>
              </div>
            </div>
          )}
        </Modal>
      </div>
  );

  return embedded ? pageContent : <OwnerLayout>{pageContent}</OwnerLayout>;
}
