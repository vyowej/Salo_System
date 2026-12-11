import UiIcon from '../../../components/common/AppIcons';
import { useState } from 'react';
import useContactNumbers, { MAX_SAVED_CONTACT_NUMBERS } from '../../../hooks/useContactNumbers';
import Button from '../../../components/common/Button';
import Badge from '../../../components/common/Badge';
import Modal from '../../../components/common/Modal';
import ContactNumberFormModal from './ContactNumberFormModal';
import './ContactNumbersManager.css';

function getLabelIcon(label) {
  switch (String(label || '').toLowerCase()) {
    case 'personal':
      return <UiIcon name="user" size={15} />;
    case 'work':
      return <UiIcon name="briefcase" size={15} />;
    default:
      return <UiIcon name="smartphone" size={15} />;
  }
}

export default function ContactNumbersManager({ hideAddButton = false }) {
  const {
    contactNumbers,
    loading,
    error,
    refreshContactNumbers,
    addContactNumber,
    updateContactNumber,
    deleteContactNumber,
    setDefaultContactNumber,
  } = useContactNumbers();

  const [formModalOpen, setFormModalOpen] = useState(false);
  const [editingContact, setEditingContact] = useState(null);
  const [deleteTarget, setDeleteTarget] = useState(null);
  const [actionBusyId, setActionBusyId] = useState(null);
  const [deleting, setDeleting] = useState(false);
  const [actionError, setActionError] = useState('');
  const [statusMessage, setStatusMessage] = useState('');

  const isLimitReached = contactNumbers.length >= MAX_SAVED_CONTACT_NUMBERS;

  const showStatus = (msg) => {
    setStatusMessage(msg);
    setActionError('');
  };

  const handleOpenAdd = () => {
    setEditingContact(null);
    setActionError('');
    setFormModalOpen(true);
  };

  const handleOpenEdit = (contact) => {
    setEditingContact(contact);
    setActionError('');
    setFormModalOpen(true);
  };

  const handleSave = async (payload) => {
    if (editingContact?.id) {
      await updateContactNumber(editingContact.id, payload);
      showStatus('Contact number updated.');
    } else {
      await addContactNumber(payload);
      showStatus('Contact number saved.');
    }
  };

  const handleSetDefault = async (contact) => {
    setActionError('');
    setStatusMessage('');
    setActionBusyId(contact.id);
    try {
      await setDefaultContactNumber(contact.id);
      showStatus(`${contact.label} (${contact.phoneNumber}) set as default.`);
    } catch (err) {
      setActionError(err?.message || 'Unable to update default contact number.');
    } finally {
      setActionBusyId(null);
    }
  };

  const handleConfirmDelete = async () => {
    if (!deleteTarget?.id) return;
    setDeleting(true);
    setActionError('');
    setStatusMessage('');
    try {
      await deleteContactNumber(deleteTarget.id);
      setDeleteTarget(null);
      showStatus('Contact number deleted.');
    } catch (err) {
      setActionError(err?.message || 'Unable to delete contact number.');
      setDeleteTarget(null);
    } finally {
      setDeleting(false);
    }
  };

  return (
    <div className="salo-contacts-manager">
      {(error || actionError) && (
        <div className="salo-contacts-feedback salo-contacts-feedback--error" role="alert">
          <span>{actionError || error}</span>
          {error && (
            <Button type="button" variant="ghost" size="sm" onClick={refreshContactNumbers}>
              Retry
            </Button>
          )}
        </div>
      )}

      {statusMessage && (
        <div className="salo-contacts-feedback salo-contacts-feedback--success" role="status">
          <span>✓ {statusMessage}</span>
        </div>
      )}

      {isLimitReached ? (
        <div className="salo-contacts-limit-banner" role="status">
          <span aria-hidden="true"><UiIcon name="info" size={15} /></span>
          <span>
            Contact number limit reached ({MAX_SAVED_CONTACT_NUMBERS} of {MAX_SAVED_CONTACT_NUMBERS} saved numbers). Delete or edit an existing number to add a new one.
          </span>
        </div>
      ) : (
        <div className="salo-contacts-toolbar">
          <span className="salo-contacts-count">
            {contactNumbers.length} of {MAX_SAVED_CONTACT_NUMBERS} saved contact numbers
          </span>
          {!hideAddButton && (
            <Button
              type="button"
              variant="primary"
              size="sm"
              onClick={handleOpenAdd}
            >
              + Add Contact Number
            </Button>
          )}
        </div>
      )}

      {loading && contactNumbers.length === 0 ? (
        <div className="salo-contacts-loading" role="status">
          Loading saved contact numbers...
        </div>
      ) : contactNumbers.length === 0 ? (
        <div className="salo-contacts-empty">
          <div className="salo-contacts-empty__icon" aria-hidden="true"><UiIcon name="smartphone" size={28} /></div>
          <h3 className="salo-contacts-empty__title">No Saved Contact Numbers Yet</h3>
          <p className="salo-contacts-empty__text">
            Save your personal, work, or alternate mobile numbers so riders can reach you easily at checkout.
          </p>
          <Button type="button" variant="primary" size="md" onClick={handleOpenAdd}>
            Add Your First Contact Number
          </Button>
        </div>
      ) : (
        <div className="salo-contacts-list">
          {contactNumbers.map((contact) => (
            <article
              key={contact.id}
              className={`salo-contact-card ${contact.isDefault ? 'is-default' : ''}`}
            >
              <div className="salo-contact-card__top">
                <div className="salo-contact-card__title-group">
                  <span className="salo-contact-card__label">
                    <span aria-hidden="true">{getLabelIcon(contact.label)}</span>
                    <span>{contact.label}</span>
                  </span>
                  {contact.isDefault && (
                    <Badge variant="success" size="sm">
                      Default
                    </Badge>
                  )}
                </div>
              </div>

              <p className="salo-contact-card__number">{contact.phoneNumber}</p>

              <div className="salo-contact-card__actions">
                {!contact.isDefault ? (
                  <button
                    type="button"
                    className="salo-contact-action-btn"
                    onClick={() => handleSetDefault(contact)}
                    disabled={actionBusyId === contact.id}
                    aria-label={`Set ${contact.label} (${contact.phoneNumber}) as default contact number`}
                  >
                    {actionBusyId === contact.id ? 'Updating...' : 'Set as Default'}
                  </button>
                ) : (
                  <span className="salo-contact-action-btn default-active">
                    ✓ Active Default
                  </span>
                )}

                <button
                  type="button"
                  className="salo-contact-action-btn"
                  onClick={() => handleOpenEdit(contact)}
                  aria-label={`Edit ${contact.label} (${contact.phoneNumber})`}
                >
                  <UiIcon name="edit" size={13} /> Edit
                </button>

                <button
                  type="button"
                  className="salo-contact-action-btn danger"
                  onClick={() => setDeleteTarget(contact)}
                  aria-label={`Delete ${contact.label} (${contact.phoneNumber})`}
                >
                  <UiIcon name="trash" size={13} /> Delete
                </button>
              </div>
            </article>
          ))}
        </div>
      )}

      <ContactNumberFormModal
        isOpen={formModalOpen}
        onClose={() => {
          setFormModalOpen(false);
          setEditingContact(null);
        }}
        onSave={handleSave}
        initialData={editingContact}
        existingContacts={contactNumbers}
      />

      <Modal
        open={Boolean(deleteTarget)}
        onClose={() => setDeleteTarget(null)}
        title="Delete Contact Number?"
        size="sm"
        footer={(
          <div className="salo-contact-delete-footer">
            <Button type="button" variant="ghost" size="md" onClick={() => setDeleteTarget(null)} disabled={deleting}>
              Cancel
            </Button>
            <Button type="button" variant="danger" size="md" onClick={handleConfirmDelete} loading={deleting} disabled={deleting}>
              Delete Number
            </Button>
          </div>
        )}
      >
        <p className="salo-contact-delete-copy">
          Are you sure you want to remove{' '}
          <strong>{deleteTarget?.label}</strong> ({deleteTarget?.phoneNumber}) from your saved contact numbers?
        </p>
      </Modal>
    </div>
  );
}
