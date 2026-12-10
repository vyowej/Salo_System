import { getRequiredDocuments } from '../constants/documentRequirements.js';
import { validateRestaurantServices } from '../constants/applicationDefaults.js';
import { validateAddressStep } from './branchHelpers.js';

export function hasUploadedEntry(entry) {
  if (!entry) return false;
  if (typeof Blob !== 'undefined' && entry instanceof Blob) return true;
  return Boolean(entry.file || entry.dataUrl || entry.previewUrl || entry.src);
}

/**
 * Validate all required fields and documents across all steps of the restaurant application.
 * Returns a list of { step, field, label, message } for any missing/invalid requirement.
 */
export function getMissingBusinessApplicationRequirements(formData = {}) {
  const missing = [];

  if (!formData.businessInfo?.restaurantName?.trim()) {
    missing.push({
      step: 1,
      field: 'restaurantName',
      label: 'Restaurant / Business Name',
      message: 'Restaurant or business name is required.',
    });
  }

  if (!formData.businessInfo?.businessPhone?.trim()) {
    missing.push({
      step: 1,
      field: 'businessPhone',
      label: 'Business Contact Number',
      message: 'Business contact number is required.',
    });
  }

  if (!formData.emailVerification?.isVerified) {
    missing.push({
      step: 1,
      field: 'verification',
      label: 'Business Email Verification',
      message: 'Please verify your business email address with OTP.',
    });
  }

  const addressErrors = validateAddressStep(formData.address || {});
  Object.entries(addressErrors).forEach(([field, message]) => {
    missing.push({
      step: 1,
      field,
      label: message.replace(/\.$/, ''),
      message,
    });
  });

  const serviceError = validateRestaurantServices(formData.configuration?.services);
  if (serviceError) {
    missing.push({
      step: 1,
      field: 'services',
      label: 'Service Options',
      message: serviceError,
    });
  }

  const requiredDocs = getRequiredDocuments().filter((d) => d.required);
  requiredDocs.forEach((doc) => {
    if (!hasUploadedEntry(formData.documents?.[doc.id])) {
      missing.push({
        step: 2,
        field: doc.id,
        label: doc.title,
        message: `${doc.title} is required.`,
      });
    }
  });

  return missing;
}
