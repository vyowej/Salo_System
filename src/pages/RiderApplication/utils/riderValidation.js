import { getVehicleDocuments, RIDER_DOC_TYPES } from '../constants/riderDocumentMatrix.js';

export function hasRiderUploadedEntry(entry) {
  if (!entry) return false;
  if (typeof Blob !== 'undefined' && entry instanceof Blob) return true;
  return Boolean(entry.file || entry.dataUrl || entry.previewUrl || entry.src);
}

/**
 * Validate all required fields and documents across the 3-step rider application.
 * Returns a list of { step, field, label, message } for any missing/invalid requirement.
 */
export function getMissingRiderApplicationRequirements(formData = {}) {
  const missing = [];

  if (!formData.personal?.firstName?.trim()) {
    missing.push({
      step: 1,
      field: 'firstName',
      label: 'First Name',
      message: 'First name is required.',
    });
  }
  if (!formData.personal?.lastName?.trim()) {
    missing.push({
      step: 1,
      field: 'lastName',
      label: 'Last Name',
      message: 'Last name is required.',
    });
  }
  if (!formData.personal?.phone?.trim()) {
    missing.push({
      step: 1,
      field: 'phone',
      label: 'Mobile Number',
      message: 'Mobile contact number is required.',
    });
  }
  if (!formData.deliveryMethod) {
    missing.push({
      step: 1,
      field: 'deliveryMethod',
      label: 'Delivery Method',
      message: 'Please choose your delivery method.',
    });
  }
  if (formData.deliveryMethod === 'motorcycle') {
    if (!formData.vehicleInfo?.plateNumber?.trim()) {
      missing.push({
        step: 1,
        field: 'plateNumber',
        label: 'Plate Number',
        message: 'Motorcycle plate number is required.',
      });
    }
  }

  if (!hasRiderUploadedEntry(formData.identity?.frontPhoto)) {
    missing.push({
      step: 2,
      field: RIDER_DOC_TYPES.GOV_ID,
      label: 'Valid Government ID',
      message: 'Valid Government ID is required.',
    });
  }

  if (formData.deliveryMethod) {
    const requiredVehDocs = getVehicleDocuments(formData.deliveryMethod).filter((d) => d.required);
    requiredVehDocs.forEach((doc) => {
      if (!hasRiderUploadedEntry(formData.vehicleDocuments?.[doc.id])) {
        missing.push({
          step: 2,
          field: doc.id,
          label: doc.title,
          message: `${doc.title} is required.`,
        });
      }
    });
  }

  return missing;
}
