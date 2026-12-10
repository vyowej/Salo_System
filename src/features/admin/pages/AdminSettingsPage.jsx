import { useEffect, useState } from 'react';
import AdminLayout from '../../../layouts/AdminLayout';
import useAdminSession from '../contexts/useAdminSession';
import { useAdminPageSearch } from '../contexts/useAdminSearch';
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
import './AdminPages.css';

export default function AdminSettingsPage({ initialSection = 'fees' }) {
  useAdminPageSearch({ disabled: true });
  const { currentAdmin } = useAdminSession();
  const sections = getSettingsSectionsForRole('admin');
  const [activeSection, setActiveSection] = useState(initialSection);

  const [baseFee, setBaseFee] = useState('25.00');
  const [baseDistanceKm, setBaseDistanceKm] = useState('1');
  const [perExtraKm, setPerExtraKm] = useState('10.00');
  const [maxFee, setMaxFee] = useState('120.00');
  const [feeSaving, setFeeSaving] = useState(false);
  const [feeNotice, setFeeNotice] = useState('');
  const [feeError, setFeeError] = useState('');

  useEffect(() => {
    let cancelled = false;
    adminApiService.getFeesConfig()
      .then((data) => {
        if (cancelled || !data) return;
        setBaseFee(String(data.base_fee_formatted ?? data.base_fee ?? '25.00'));
        setBaseDistanceKm(String(data.base_distance_km ?? '1'));
        setPerExtraKm(String(data.per_extra_km_formatted ?? data.per_extra_km ?? '10.00'));
        setMaxFee(String(data.max_fee_formatted ?? data.max_fee ?? '120.00'));
      })
      .catch(() => {});
    return () => {
      cancelled = true;
    };
  }, []);

  const handleSaveFees = async (e) => {
    e.preventDefault();
    setFeeSaving(true);
    setFeeNotice('');
    setFeeError('');
    try {
      const updated = await adminApiService.updateFeesConfig({
        base_fee: baseFee.trim(),
        base_distance_km: baseDistanceKm.trim(),
        per_extra_km: perExtraKm.trim(),
        max_fee: maxFee.trim(),
        reason: 'Updated delivery fee settings from Admin Settings.',
      });
      setBaseFee(String(updated?.base_fee_formatted ?? updated?.base_fee ?? baseFee));
      setBaseDistanceKm(String(updated?.base_distance_km ?? baseDistanceKm));
      setPerExtraKm(String(updated?.per_extra_km_formatted ?? updated?.per_extra_km ?? perExtraKm));
      setMaxFee(String(updated?.max_fee_formatted ?? updated?.max_fee ?? maxFee));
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

  const initials = (currentAdmin.name || 'A')
    .split(/\s+/)
    .map((part) => part[0])
    .slice(0, 2)
    .join('')
    .toUpperCase();

  return (
    <AdminLayout>
      <UnifiedSettingsShell
        role="admin"
        title="Admin settings"
        subtitle="Manage platform delivery fees and your administrator account."
        sections={sections}
        activeSection={activeSection}
        onSectionChange={setActiveSection}
        embedded
      >
        {activeSection === 'fees' && (
          <SettingsCard
            title="Delivery & Order Fees"
            description="Base delivery fee covers the base distance, plus extra per-km up to the maximum cap. Small order fee (₱15 under ₱100) applies automatically on delivery orders."
          >
            <form onSubmit={handleSaveFees} style={{ display: 'flex', flexDirection: 'column', gap: '12px' }}>
              <div className="salo-settings-form-grid">
                <SettingsField id="admin-base-fee" label="Base Delivery Fee (₱)">
                  <input id="admin-base-fee" type="number" step="0.01" min="0" value={baseFee} onChange={(e) => setBaseFee(e.target.value)} />
                </SettingsField>
                <SettingsField id="admin-base-km" label="Base Distance (km)">
                  <input id="admin-base-km" type="number" step="1" min="1" value={baseDistanceKm} onChange={(e) => setBaseDistanceKm(e.target.value)} />
                </SettingsField>
                <SettingsField id="admin-extra-km" label="Extra Rate per km (₱)">
                  <input id="admin-extra-km" type="number" step="0.01" min="0" value={perExtraKm} onChange={(e) => setPerExtraKm(e.target.value)} />
                </SettingsField>
                <SettingsField id="admin-max-fee" label="Maximum Delivery Fee Cap (₱)">
                  <input id="admin-max-fee" type="number" step="0.01" min="0" value={maxFee} onChange={(e) => setMaxFee(e.target.value)} />
                </SettingsField>
              </div>
              <p className="salo-settings-field-hint" style={{ margin: 0 }}>
                Small Order Fee: <strong>₱15.00</strong> automatically applies to delivery orders below <strong>₱100.00</strong>.
              </p>
              {feeError && <p role="alert" style={{ margin: 0, color: '#b91c1c', fontSize: '12px', fontWeight: 600 }}>{feeError}</p>}
              {feeNotice && <p role="status" style={{ margin: 0, color: '#15803d', fontSize: '12px', fontWeight: 600 }}>{feeNotice}</p>}
              <div>
                <Button type="submit" variant="primary" size="sm" disabled={feeSaving}>
                  {feeSaving ? 'Saving...' : 'Save Fee Settings'}
                </Button>
              </div>
            </form>
          </SettingsCard>
        )}

        {activeSection === 'account' && (
          <SettingsAccountSection
            name={currentAdmin.name}
            email={currentAdmin.email}
            initials={initials}
            roleLabel="Administrator"
          />
        )}

        {activeSection === 'security' && <SettingsPasswordCard />}

        {activeSection === 'preferences' && <SettingsPreferencesSection />}
      </UnifiedSettingsShell>
    </AdminLayout>
  );
}
