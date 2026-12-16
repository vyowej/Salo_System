import { useCallback, useEffect, useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import AdminLayout from '../../../layouts/AdminLayout';
import useAdminSession from '../contexts/useAdminSession';
import { useAdminPageSearch } from '../contexts/useAdminSearch';
import { hasAdminPermission } from '../constants';
import adminApiService from '../../../services/adminApiService';
import Button from '../../../components/common/Button';
import UnifiedSettingsShell from '../../../components/settings/UnifiedSettingsShell';
import {
  SettingsAccountSection,
  SettingsCard,
  SettingsField,
  SettingsPasswordCard,
  SettingsPreferencesSection,
} from '../../../components/settings/SettingsPrimitives';
import { getSettingsSectionsForRole } from '../../../config/settingsConfig';
import { formatPeso } from '../utils/format';
import './AdminPages.css';

function computeSampleFee(distanceKm, baseFee, baseDistanceKm, perExtraKm, maxFee) {
  const base = Number.isFinite(baseFee) && baseFee >= 0 ? baseFee : 0;
  const baseDist = Number.isFinite(baseDistanceKm) && baseDistanceKm >= 1 ? baseDistanceKm : 1;
  const extraRate = Number.isFinite(perExtraKm) && perExtraKm >= 0 ? perExtraKm : 0;
  const cap = Number.isFinite(maxFee) && maxFee >= base ? maxFee : base;
  const extraKm = Math.max(0, distanceKm - baseDist);
  return Math.min(cap, base + extraKm * extraRate);
}

export default function AdminSettingsPage({ initialSection = 'fees' }) {
  useAdminPageSearch({ disabled: true });
  const { currentAdmin } = useAdminSession();
  const sections = getSettingsSectionsForRole('admin');
  const [activeSection, setActiveSection] = useState(initialSection);

  const [baseFee, setBaseFee] = useState('25.00');
  const [baseDistanceKm, setBaseDistanceKm] = useState('1');
  const [perExtraKm, setPerExtraKm] = useState('10.00');
  const [maxFee, setMaxFee] = useState('120.00');
  const [savedFees, setSavedFees] = useState({
    baseFee: '25.00',
    baseDistanceKm: '1',
    perExtraKm: '10.00',
    maxFee: '120.00',
  });
  const [isEditingFees, setIsEditingFees] = useState(false);
  const [feeLoading, setFeeLoading] = useState(true);
  const [feeLoadError, setFeeLoadError] = useState('');
  const [feeSaving, setFeeSaving] = useState(false);
  const [feeNotice, setFeeNotice] = useState('');
  const [feeError, setFeeError] = useState('');

  const role = currentAdmin?.role;
  const canEditFees = hasAdminPermission(role, 'fees', 'edit');
  const canViewServiceAreas = hasAdminPermission(role, 'serviceAreas', 'view');
  const canViewDiscounts = hasAdminPermission(role, 'discounts', 'view');
  const canViewAdmins = hasAdminPermission(role, 'administrators', 'view');
  const canViewActivity = hasAdminPermission(role, 'activity', 'view');

  const loadFeesConfig = useCallback(async () => {
    setFeeLoading(true);
    setFeeLoadError('');
    try {
      const data = await adminApiService.getFeesConfig();
      if (data) {
        const nextFees = {
          baseFee: String(data.base_fee_formatted ?? data.base_fee ?? '25.00'),
          baseDistanceKm: String(data.base_distance_km ?? '1'),
          perExtraKm: String(data.per_extra_km_formatted ?? data.per_extra_km ?? '10.00'),
          maxFee: String(data.max_fee_formatted ?? data.max_fee ?? '120.00'),
        };
        setBaseFee(nextFees.baseFee);
        setBaseDistanceKm(nextFees.baseDistanceKm);
        setPerExtraKm(nextFees.perExtraKm);
        setMaxFee(nextFees.maxFee);
        setSavedFees(nextFees);
      }
    } catch (err) {
      setFeeLoadError(err?.message || 'Unable to load current delivery fee settings.');
    } finally {
      setFeeLoading(false);
    }
  }, []);

  useEffect(() => {
    loadFeesConfig();
  }, [loadFeesConfig]);

  const parsedFees = useMemo(() => ({
    base: Number(baseFee),
    baseDist: Number(baseDistanceKm),
    extra: Number(perExtraKm),
    cap: Number(maxFee),
  }), [baseFee, baseDistanceKm, perExtraKm, maxFee]);

  const handleCancelFeesEdit = () => {
    setBaseFee(savedFees.baseFee);
    setBaseDistanceKm(savedFees.baseDistanceKm);
    setPerExtraKm(savedFees.perExtraKm);
    setMaxFee(savedFees.maxFee);
    setFeeError('');
    setIsEditingFees(false);
  };

  const handleSaveFees = async (e) => {
    e.preventDefault();
    if (!canEditFees || !isEditingFees) return;

    setFeeNotice('');
    setFeeError('');

    const { base, baseDist, extra, cap } = parsedFees;
    if (!Number.isFinite(base) || base < 0) {
      setFeeError('Base delivery fee must be 0 or greater.');
      return;
    }
    if (!Number.isFinite(baseDist) || baseDist < 1) {
      setFeeError('Base distance must be at least 1 km.');
      return;
    }
    if (!Number.isFinite(extra) || extra < 0) {
      setFeeError('Extra rate per km must be 0 or greater.');
      return;
    }
    if (!Number.isFinite(cap) || cap < base) {
      setFeeError('Maximum delivery fee cap must be greater than or equal to the base delivery fee.');
      return;
    }

    setFeeSaving(true);
    try {
      const updated = await adminApiService.updateFeesConfig({
        base_fee: baseFee.trim(),
        base_distance_km: baseDistanceKm.trim(),
        per_extra_km: perExtraKm.trim(),
        max_fee: maxFee.trim(),
        reason: 'Updated delivery fee settings from Admin Settings.',
      });
      const nextFees = {
        baseFee: String(updated?.base_fee_formatted ?? updated?.base_fee ?? baseFee),
        baseDistanceKm: String(updated?.base_distance_km ?? baseDistanceKm),
        perExtraKm: String(updated?.per_extra_km_formatted ?? updated?.per_extra_km ?? perExtraKm),
        maxFee: String(updated?.max_fee_formatted ?? updated?.max_fee ?? maxFee),
      };
      setBaseFee(nextFees.baseFee);
      setBaseDistanceKm(nextFees.baseDistanceKm);
      setPerExtraKm(nextFees.perExtraKm);
      setMaxFee(nextFees.maxFee);
      setSavedFees(nextFees);
      setIsEditingFees(false);
      setFeeNotice('Delivery fee settings updated for new checkouts.');
      window.dispatchEvent(new CustomEvent('salo:deliveryFeeUpdated', {
        detail: { flat_delivery_fee: Number(updated?.base_fee ?? baseFee) },
      }));
    } catch (err) {
      setFeeError(err?.message || 'Unable to update delivery fee settings.');
    } finally {
      setFeeSaving(false);
    }
  };

  const initials = (currentAdmin?.name || 'A')
    .split(/\s+/)
    .filter(Boolean)
    .map((part) => part[0])
    .slice(0, 2)
    .join('')
    .toUpperCase() || 'A';

  const platformModuleLinks = useMemo(() => [
    canViewServiceAreas && {
      to: '/admin/service-areas',
      label: 'Service Areas',
      desc: 'Manage active provinces, cities, and barangays.',
    },
    canViewDiscounts && {
      to: '/admin/discounts',
      label: 'Discounts & Promotions',
      desc: 'Create and manage platform-wide promo codes.',
    },
    canViewAdmins && {
      to: '/admin/administrators',
      label: 'Administrators',
      desc: 'Manage admin accounts, roles, and access.',
    },
    canViewActivity && {
      to: '/admin/activity',
      label: 'Activity Logs',
      desc: 'Inspect read-only administrative audit history.',
    },
  ].filter(Boolean), [canViewActivity, canViewAdmins, canViewDiscounts, canViewServiceAreas]);

  const renderSection = (sectionId) => {
    if (sectionId === 'fees') {
      return (
        <>
          <SettingsCard
            title="Delivery & Order Fees"
            description="Base delivery fee covers the base distance, plus extra per-km up to the maximum cap. Small order fee (₱15 under ₱100) applies automatically on delivery orders."
            actions={canEditFees && !isEditingFees ? (
              <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={feeLoading}
                onClick={() => {
                  setFeeError('');
                  setFeeNotice('');
                  setIsEditingFees(true);
                }}
              >
                Edit fees
              </Button>
            ) : null}
          >
            {feeLoadError && (
              <div
                role="alert"
                style={{
                  display: 'flex',
                  justifyContent: 'space-between',
                  alignItems: 'center',
                  gap: 12,
                  padding: '10px 12px',
                  marginBottom: 12,
                  borderRadius: 8,
                  background: 'var(--status-error-bg)',
                  color: 'var(--status-error-text)',
                  fontSize: '0.8125rem',
                }}
              >
                <span>{feeLoadError}</span>
                <Button type="button" variant="outline" size="sm" onClick={loadFeesConfig}>
                  Retry
                </Button>
              </div>
            )}

            <form onSubmit={handleSaveFees} style={{ display: 'flex', flexDirection: 'column', gap: '14px' }}>
              <div className="salo-settings-form-grid">
                <SettingsField id="admin-base-fee" label="Base Delivery Fee (₱)">
                  <input
                    id="admin-base-fee"
                    type="number"
                    step="0.01"
                    min="0"
                    value={baseFee}
                    readOnly={!isEditingFees}
                    disabled={feeLoading || !canEditFees || !isEditingFees}
                    onChange={(e) => setBaseFee(e.target.value)}
                  />
                </SettingsField>
                <SettingsField id="admin-base-km" label="Base Distance (km)">
                  <input
                    id="admin-base-km"
                    type="number"
                    step="1"
                    min="1"
                    value={baseDistanceKm}
                    readOnly={!isEditingFees}
                    disabled={feeLoading || !canEditFees || !isEditingFees}
                    onChange={(e) => setBaseDistanceKm(e.target.value)}
                  />
                </SettingsField>
                <SettingsField id="admin-extra-km" label="Extra Rate per km (₱)">
                  <input
                    id="admin-extra-km"
                    type="number"
                    step="0.01"
                    min="0"
                    value={perExtraKm}
                    readOnly={!isEditingFees}
                    disabled={feeLoading || !canEditFees || !isEditingFees}
                    onChange={(e) => setPerExtraKm(e.target.value)}
                  />
                </SettingsField>
                <SettingsField id="admin-max-fee" label="Maximum Delivery Fee Cap (₱)">
                  <input
                    id="admin-max-fee"
                    type="number"
                    step="0.01"
                    min="0"
                    value={maxFee}
                    readOnly={!isEditingFees}
                    disabled={feeLoading || !canEditFees || !isEditingFees}
                    onChange={(e) => setMaxFee(e.target.value)}
                  />
                </SettingsField>
              </div>

              <div
                style={{
                  display: 'flex',
                  flexWrap: 'wrap',
                  gap: '12px 20px',
                  padding: '10px 14px',
                  borderRadius: 10,
                  background: 'var(--bg-secondary)',
                  fontSize: '0.8125rem',
                  color: 'var(--text-secondary)',
                }}
              >
                <span>
                  <strong style={{ color: 'var(--text-primary)' }}>Live preview:</strong>
                </span>
                {[1, 3, 8].map((km) => (
                  <span key={km}>
                    {km} km ={' '}
                    <strong style={{ color: 'var(--text-primary)' }}>
                      {formatPeso(
                        computeSampleFee(km, parsedFees.base, parsedFees.baseDist, parsedFees.extra, parsedFees.cap),
                      )}
                    </strong>
                  </span>
                ))}
              </div>

              <p className="salo-settings-field-hint" style={{ margin: 0 }}>
                Small Order Fee: <strong>₱15.00</strong> automatically applies to delivery orders below <strong>₱100.00</strong>.
              </p>

              {!canEditFees && (
                <p className="salo-settings-field-hint" style={{ margin: 0 }}>
                  Your administrator role has read-only access to fee settings.
                </p>
              )}

              {feeError && (
                <p role="alert" style={{ margin: 0, color: 'var(--status-error-text)', fontSize: '0.8125rem', fontWeight: 600 }}>
                  {feeError}
                </p>
              )}
              {feeNotice && (
                <p role="status" style={{ margin: 0, color: 'var(--status-success-text)', fontSize: '0.8125rem', fontWeight: 600 }}>
                  {feeNotice}
                </p>
              )}

              {canEditFees && isEditingFees && (
                <div style={{ display: 'flex', gap: '8px', flexWrap: 'wrap' }}>
                  <Button type="submit" variant="primary" size="sm" disabled={feeLoading || feeSaving}>
                    {feeSaving ? 'Saving...' : 'Save Fee Settings'}
                  </Button>
                  <Button type="button" variant="outline" size="sm" disabled={feeSaving} onClick={handleCancelFeesEdit}>
                    Cancel
                  </Button>
                </div>
              )}
            </form>
          </SettingsCard>

          {platformModuleLinks.length > 0 && (
            <SettingsCard
              title="Platform Configuration"
              description="Quick access to other platform-wide operational and governance settings."
            >
              <ul className="admin-detail-list" style={{ margin: 0 }}>
                {platformModuleLinks.map((mod) => (
                  <li key={mod.to}>
                    <strong>{mod.label}</strong>
                    <div className="admin-muted" style={{ margin: '4px 0 8px' }}>{mod.desc}</div>
                    <Link to={mod.to} className="admin-settings-security-link">
                      Open {mod.label} →
                    </Link>
                  </li>
                ))}
              </ul>
            </SettingsCard>
          )}
        </>
      );
    }

    if (sectionId === 'account') {
      return (
        <SettingsAccountSection
          role="admin"
          profileName={currentAdmin?.name}
          profileEmail={currentAdmin?.email}
          profileInitials={initials}
          emailValue={currentAdmin?.email}
          onNavigateToSecurity={() => setActiveSection('security')}
        />
      );
    }

    if (sectionId === 'security') {
      return (
        <>
          <SettingsPasswordCard role="admin" />
          <SettingsCard
            title="Active Sessions"
            description="Review your current administrator session and revoke access from any other signed-in devices."
          >
            <div>
              <Link to="/admin/settings/security">
                <Button type="button" variant="outline" size="sm">
                  Manage Active Sessions →
                </Button>
              </Link>
            </div>
          </SettingsCard>
        </>
      );
    }

    if (sectionId === 'preferences') {
      return <SettingsPreferencesSection />;
    }

    return null;
  };

  return (
    <AdminLayout>
      <UnifiedSettingsShell
        role="admin"
        title="Admin settings"
        subtitle="Manage platform delivery fees and your administrator account."
        sections={sections}
        activeSection={activeSection}
        onSectionChange={setActiveSection}
        renderSection={renderSection}
      />
    </AdminLayout>
  );
}
