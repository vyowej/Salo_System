import { useState, useCallback, useEffect, useRef } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { useAuth } from '../../hooks/useAuth';
import Button from '../../components/common/Button';
import { Input, Select } from '../../components/forms';
import RiderApplicationHeader from './components/RiderApplicationHeader';
import RiderApplicationProgress from './components/RiderApplicationProgress';
import DeliveryMethodStep from './components/DeliveryMethodStep';
import RiderDocumentUploadCard from './components/RiderDocumentUploadCard';
import RiderAgreementStep from './components/RiderAgreementStep';
import ApplicationSuccess from './components/ApplicationSuccess';
import ExitConfirmModal from './components/ExitConfirmModal';
import {
  INITIAL_RIDER_APPLICATION_STATE,
  RIDER_APPLICATION_STEPS,
} from './constants/riderApplicationDefaults';
import { getVehicleDocuments, RIDER_DOC_CATALOG, RIDER_DOC_TYPES } from './constants/riderDocumentMatrix';
import {
  saveRiderDraft,
  loadRiderDraft,
  clearRiderDraft,
  restoreRiderDraftFiles,
  isRiderDraftOwnedByUser,
} from './services/riderDraftStorage';
import { getMissingRiderApplicationRequirements } from './utils/riderValidation';
import applicationService from '../../services/applicationService';
import addressService from '../../services/addressService';
import { hasAddressData, mapSavedAddressToForm } from '../../utils/applicationAddressPrefill';
import {
  isActiveOrApprovedRiderApplication,
  resolveRiderActiveApplicationConflictRedirect,
} from './services/riderConflictHelper';
import { resolveUploadableFile, mapAccountTypeToEnum } from '../../services/formDataHelper';
import './RiderApplicationPage.css';

export default function RiderApplicationPage() {
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();
  const { user } = useAuth();

  // Load existing draft from persistent storage on mount (only if owned by current user)
  const [initialDraft, setInitialDraft] = useState(() => {
    try {
      return loadRiderDraft(user);
    } catch {
      return null;
    }
  });

  // Wizard Step State (3 steps)
  const [currentStep, setCurrentStep] = useState(() => {
    const stepQuery = parseInt(searchParams.get('step') || '', 10);
    if (stepQuery >= 1 && stepQuery <= 3) return stepQuery;
    if (initialDraft && initialDraft.currentStep >= 1 && initialDraft.currentStep <= 3) {
      return initialDraft.currentStep;
    }
    return 1;
  });

  const [completedSteps, setCompletedSteps] = useState(() => {
    if (initialDraft && Array.isArray(initialDraft.completedSteps) && initialDraft.completedSteps.length > 0) {
      const steps = initialDraft.completedSteps;
      if (!initialDraft.formData?.emailVerification?.isVerified) {
        return steps.filter((s) => s !== 1);
      }
      return steps;
    }
    return [];
  });

  // Form State initialized from persistent draft if available (including photos and files)
  const [formData, setFormData] = useState(() => {
    if (initialDraft && initialDraft.formData) {
      return {
        ...INITIAL_RIDER_APPLICATION_STATE,
        ...initialDraft.formData,
        identity: {
          ...INITIAL_RIDER_APPLICATION_STATE.identity,
          ...(initialDraft.formData.identity || {}),
        },
        vehicleInfo: {
          ...INITIAL_RIDER_APPLICATION_STATE.vehicleInfo,
          ...(initialDraft.formData.vehicleInfo || {}),
        },
        personal: {
          ...INITIAL_RIDER_APPLICATION_STATE.personal,
          ...(initialDraft.formData.personal || {}),
          address: {
            ...INITIAL_RIDER_APPLICATION_STATE.personal.address,
            ...(initialDraft.formData.personal?.address || {}),
          },
        },
        emergency: {
          ...INITIAL_RIDER_APPLICATION_STATE.emergency,
          ...(initialDraft.formData.emergency || {}),
        },
        payout: {
          ...INITIAL_RIDER_APPLICATION_STATE.payout,
          ...(initialDraft.formData.payout || {}),
        },
        declarations: {
          ...INITIAL_RIDER_APPLICATION_STATE.declarations,
          ...(initialDraft.formData.declarations || {}),
        },
        vehicleDocuments: initialDraft.formData.vehicleDocuments || {},
        clearanceDocuments: initialDraft.formData.clearanceDocuments || {},
      };
    }
    return INITIAL_RIDER_APPLICATION_STATE;
  });

  const [validationErrors, setValidationErrors] = useState({});
  const [isDraftSaved, setIsDraftSaved] = useState(false);
  const [savingDraft, setSavingDraft] = useState(false);
  const [lastSavedTime, setLastSavedTime] = useState(() => initialDraft?.savedAt || null);
  const [saveError, setSaveError] = useState(null);
  const [isDirty, setIsDirty] = useState(false);

  const [exitModalOpen, setExitModalOpen] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const submitInFlightRef = useRef(false);
  const [submittedData, setSubmittedData] = useState(null);
  const [existingActiveApp, setExistingActiveApp] = useState(null);
  const [savedAddresses, setSavedAddresses] = useState([]);
  const [usingSavedAddress, setUsingSavedAddress] = useState(false);
  const [saveAddressToAccount, setSaveAddressToAccount] = useState(false);

  useEffect(() => {
    if (!user) return;
    let active = true;
    addressService.loadAddresses()
      .then((list) => {
        if (!active) return;
        const rows = Array.isArray(list) ? list : [];
        setSavedAddresses(rows);
        const defaultAddr = rows.find((a) => a.isDefault) || rows[0] || null;
        if (defaultAddr) {
          setFormData((prev) => {
            if (hasAddressData(prev.personal?.address)) return prev;
            const mapped = mapSavedAddressToForm(defaultAddr);
            setUsingSavedAddress(true);
            return {
              ...prev,
              personal: {
                ...prev.personal,
                address: {
                  ...prev.personal.address,
                  ...mapped,
                },
              },
              emergency: {
                ...prev.emergency,
                preferredCity: mapped.city || prev.emergency.preferredCity,
              },
            };
          });
        }
      })
      .catch(() => {});
    return () => {
      active = false;
    };
  }, [user]);

  // If auth user resolves or switches and initialDraft does not belong to them, reset immediately;
  // otherwise restore any binary files/PDFs from IndexedDB.
  useEffect(() => {
    if (!user) return;
    if (initialDraft && !isRiderDraftOwnedByUser(initialDraft, user)) {
      clearRiderDraft(user?.id ?? user?.user_id ?? null);
      setInitialDraft(null);
      setFormData(INITIAL_RIDER_APPLICATION_STATE);
      setCurrentStep(1);
      setCompletedSteps([]);
      setLastSavedTime(null);
      setIsDraftSaved(false);
      setIsDirty(false);
      return;
    }
    if (initialDraft) {
      let active = true;
      restoreRiderDraftFiles(initialDraft.formData, user?.id ?? user?.user_id ?? null)
        .then((restored) => {
          if (active && restored) {
            setFormData((prev) => ({ ...prev, ...restored }));
          }
        })
        .catch(() => {});
      return () => {
        active = false;
      };
    }
  }, [user, initialDraft]);

  useEffect(() => {
    let active = true;
    (async () => {
      try {
        const current = await applicationService.getCurrentRiderApplication();
        if (active && isActiveOrApprovedRiderApplication(current)) {
          setExistingActiveApp(current);
        }
      } catch {
        // Non-blocking check on mount
      }
    })();
    return () => {
      active = false;
    };
  }, []);

  // Sync step from query param if changed externally
  useEffect(() => {
    const stepQuery = parseInt(searchParams.get('step') || '', 10);
    if (stepQuery >= 1 && stepQuery <= 10 && stepQuery !== currentStep) {
      setCurrentStep(stepQuery);
    }
  }, [searchParams, currentStep]);

  // Guard against accidental page reload or tab closure when unsaved changes exist
  useEffect(() => {
    const handleBeforeUnload = (event) => {
      if (isDirty) {
        event.preventDefault();
        event.returnValue = '';
      }
    };

    window.addEventListener('beforeunload', handleBeforeUnload);
    return () => {
      window.removeEventListener('beforeunload', handleBeforeUnload);
    };
  }, [isDirty]);

  // Save Draft locally to persistent storage (preserving all fields, documents, and photos)
  const saveDraftLocally = useCallback(async () => {
    if (savingDraft) return false;
    setSavingDraft(true);
    setSaveError(null);

    try {
      const result = await saveRiderDraft({
        formData,
        currentStep,
        completedSteps,
        ownerUserId: user?.id ?? user?.user_id ?? null,
        ownerEmail: user?.email ?? null,
      });

      setIsDraftSaved(true);
      setLastSavedTime(result.savedAt);
      setIsDirty(false);

      setTimeout(() => {
        setIsDraftSaved(false);
      }, 3500);

      return true;
    } catch (e) {
      console.warn('Unable to save draft to storage', e);
      setSaveError(e.message || 'Failed to save draft. Storage quota may be exceeded.');
      return false;
    } finally {
      setSavingDraft(false);
    }
  }, [formData, currentStep, completedSteps, savingDraft, user]);

  // Auto-prefill personal name, phone, and verified email from account
  useEffect(() => {
    if (!user) return;
    setFormData((prev) => ({
      ...prev,
      emailVerification: {
        ...prev.emailVerification,
        email: prev.emailVerification?.email || user.email || '',
        isVerified: true,
        verifiedEmail: prev.emailVerification?.verifiedEmail || user.email || '',
      },
      personal: {
        ...prev.personal,
        firstName: prev.personal?.firstName || user.first_name || '',
        lastName: prev.personal?.lastName || user.last_name || '',
        phone: prev.personal?.phone || user.phone || user.phone_number || '',
        email: prev.personal?.email || user.email || '',
      },
    }));
  }, [user]);

  // Step Validation Functions (3-Step Flow)
  const validateStep = (stepNumber) => {
    const errors = {};

    // Step 1: Personal & Vehicle Info
    if (stepNumber === 1) {
      if (!formData.personal.firstName?.trim()) {
        errors.firstName = 'First name is required.';
      }
      if (!formData.personal.lastName?.trim()) {
        errors.lastName = 'Last name is required.';
      }
      if (!formData.personal.phone?.trim()) {
        errors.phone = 'Mobile contact number is required.';
      }
      if (!formData.deliveryMethod) {
        errors.deliveryMethod = 'Please choose your delivery method.';
      }
      if (formData.deliveryMethod === 'motorcycle') {
        if (!formData.vehicleInfo.plateNumber?.trim()) {
          errors.plateNumber = 'Plate number is required for motorcycle delivery.';
        }
      }
    }

    // Step 2: Required Documents
    if (stepNumber === 2) {
      if (!formData.identity?.frontPhoto) {
        errors[RIDER_DOC_TYPES.GOV_ID] = 'Valid Government ID is required.';
      }
      const requiredDocs = getVehicleDocuments(formData.deliveryMethod).filter((d) => d.required);
      for (const reqDoc of requiredDocs) {
        const entry = formData.vehicleDocuments?.[reqDoc.id];
        const hasDoc = Boolean(entry?.name || entry?.dataUrl || entry?.previewUrl || entry?.file);
        if (!hasDoc) {
          errors[reqDoc.id] = `${reqDoc.title} is required.`;
        }
      }
    }

    // Step 3: Agreement
    if (stepNumber === 3) {
      if (!formData.declarations.termsAgreed) {
        errors.termsAgreed = 'You must accept the Rider Partner Agreement to submit.';
      }
    }

    setValidationErrors(errors);
    return Object.keys(errors).length === 0;
  };

  const handleNextStep = () => {
    if (!validateStep(currentStep)) {
      window.scrollTo({ top: 120, behavior: 'smooth' });
      return;
    }

    if (!completedSteps.includes(currentStep)) {
      setCompletedSteps((prev) => [...prev, currentStep]);
    }

    if (currentStep < 3) {
      setCurrentStep((prev) => prev + 1);
      window.scrollTo({ top: 0, behavior: 'smooth' });
    }
  };

  const handlePrevStep = () => {
    if (currentStep > 1) {
      setCurrentStep((prev) => prev - 1);
      window.scrollTo({ top: 0, behavior: 'smooth' });
    }
  };

  const handleDirectStepJump = (targetStep) => {
    setCurrentStep(targetStep);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  // Updaters for state — each marks form dirty
  const handleEmailVerificationChange = (nextVerification) => {
    setIsDirty(true);
    setFormData((prev) => ({
      ...prev,
      emailVerification: nextVerification,
      personal: {
        ...prev.personal,
        email: nextVerification.verifiedEmail || nextVerification.email || prev.personal.email,
      },
    }));
    if (nextVerification.isVerified) {
      setCompletedSteps((prev) => (prev.includes(1) ? prev : [...prev, 1]));
    } else {
      setCompletedSteps((prev) => prev.filter((s) => s !== 1));
    }
    setValidationErrors((prev) => ({
      ...prev,
      verification: null,
      email: null,
    }));
  };

  const handlePersonalChange = (nextPersonal) => {
    setIsDirty(true);
    setFormData((prev) => ({ ...prev, personal: nextPersonal }));
    setValidationErrors((prev) => ({
      ...prev,
      firstName: null,
      lastName: null,
      dateOfBirth: null,
      phone: null,
      street: null,
      postalCode: null,
    }));
  };

  const handleIdentityChange = (nextIdentity) => {
    setIsDirty(true);
    setFormData((prev) => ({ ...prev, identity: nextIdentity }));
    setValidationErrors((prev) => ({
      ...prev,
      idNumber: null,
      expiryDate: null,
      frontPhoto: null,
      selfiePhoto: null,
    }));
  };

  const handleSelectDeliveryMethod = (methodKey) => {
    setIsDirty(true);
    setFormData((prev) => ({ ...prev, deliveryMethod: methodKey }));
    setValidationErrors((prev) => ({ ...prev, deliveryMethod: null }));
  };

  const handleVehicleInfoChange = (nextVehicleInfo) => {
    setIsDirty(true);
    setFormData((prev) => ({ ...prev, vehicleInfo: nextVehicleInfo }));
    setValidationErrors((prev) => ({
      ...prev,
      motoBrand: null,
      motoModel: null,
      plateNumber: null,
      ownerName: null,
      bikeBrand: null,
      ebikeBrand: null,
      escooterBrand: null,
    }));
  };

  const handleVehicleDocumentUpload = (docId, fileData) => {
    setIsDirty(true);
    setFormData((prev) => ({
      ...prev,
      vehicleDocuments: {
        ...prev.vehicleDocuments,
        [docId]: fileData,
      },
    }));
    setValidationErrors((prev) => ({ ...prev, [docId]: null }));
  };

  const handleVehicleDocumentRemove = (docId) => {
    setIsDirty(true);
    setFormData((prev) => {
      const nextDocs = { ...prev.vehicleDocuments };
      delete nextDocs[docId];
      return { ...prev, vehicleDocuments: nextDocs };
    });
  };

  const handleClearanceUpload = (docId, fileData) => {
    setIsDirty(true);
    setFormData((prev) => ({
      ...prev,
      clearanceDocuments: {
        ...prev.clearanceDocuments,
        [docId]: fileData,
      },
    }));
    setValidationErrors((prev) => ({
      ...prev,
      [docId]: null,
      primaryClearance: null,
    }));
  };

  const handleClearanceRemove = (docId) => {
    setIsDirty(true);
    setFormData((prev) => {
      const nextDocs = { ...prev.clearanceDocuments };
      delete nextDocs[docId];
      return { ...prev, clearanceDocuments: nextDocs };
    });
  };

  const handleEmergencyChange = (nextEmergency) => {
    setIsDirty(true);
    setFormData((prev) => ({ ...prev, emergency: nextEmergency }));
    setValidationErrors((prev) => ({
      ...prev,
      contactName: null,
      phone: null,
      preferredCity: null,
    }));
  };

  const handlePayoutChange = (nextPayout) => {
    setIsDirty(true);
    setFormData((prev) => ({ ...prev, payout: nextPayout }));
    setValidationErrors((prev) => ({
      ...prev,
      accountHolder: null,
      accountNumber: null,
    }));
  };

  // Robust declaration handler supporting both (field, checked) and object signature
  const handleDeclarationChange = (arg1, arg2) => {
    setIsDirty(true);
    if (typeof arg1 === 'object' && arg1 !== null) {
      setFormData((prev) => ({
        ...prev,
        declarations: {
          ...prev.declarations,
          ...arg1,
        },
      }));
    } else {
      setFormData((prev) => ({
        ...prev,
        declarations: {
          ...prev.declarations,
          [arg1]: arg2,
        },
      }));
      setValidationErrors((prev) => ({ ...prev, [arg1]: null }));
    }
  };

  const handleSubmitApplication = async () => {
    if (submitting || submitInFlightRef.current) return;
    if (!validateStep(3)) {
      window.scrollTo({ top: 100, behavior: 'smooth' });
      return;
    }

    submitInFlightRef.current = true;
    setSubmitting(true);
    setValidationErrors((prev) => ({ ...prev, submit: undefined }));

    try {
      const fd = new FormData();
      const mapGovIdType = (label) => {
        const lower = String(label || '').toLowerCase();
        if (lower.includes('philid') || lower.includes('national id')) return 'philid';
        if (lower.includes('driver')) return 'drivers_license';
        if (lower.includes('passport')) return 'passport';
        if (lower.includes('umid')) return 'umid';
        if (lower.includes('sss')) return 'sss';
        if (lower.includes('postal')) return 'postal_id';
        if (lower.includes('prc')) return 'prc';
        if (lower.includes('voter') || lower.includes('comelec')) return 'voters_comelec';
        return 'other';
      };

      const mapGender = (val) => {
        const lower = String(val || '').toLowerCase();
        if (lower === 'male') return 'male';
        if (lower === 'female') return 'female';
        if (lower.includes('non')) return 'non_binary_other';
        return 'prefer_not_to_say';
      };

      const mapOwnership = (val) => {
        const lower = String(val || '').toLowerCase();
        if (lower.includes('family')) return 'family_owned';
        if (lower.includes('borrow')) return 'borrowed';
        if (lower.includes('rent') || lower.includes('leas')) return 'rented_leased';
        if (lower.includes('company')) return 'company_owned';
        return 'personally_owned';
      };

      const mapBikeType = (val) => {
        const lower = String(val || '').toLowerCase();
        if (lower.includes('road')) return 'road';
        if (lower.includes('mountain') || lower.includes('mtb')) return 'mountain';
        if (lower.includes('city') || lower.includes('commuter')) return 'city_commuter';
        if (lower.includes('fold')) return 'folding';
        if (lower.includes('gravel')) return 'gravel';
        if (lower.includes('cargo')) return 'cargo';
        return 'other';
      };

      const mapRelationship = (val) => {
        const lower = String(val || '').toLowerCase();
        if (lower.includes('parent')) return 'parent';
        if (lower.includes('spouse') || lower.includes('partner')) return 'spouse_partner';
        if (lower.includes('sibling')) return 'sibling';
        if (lower.includes('child')) return 'child';
        if (lower.includes('relative')) return 'relative';
        if (lower.includes('friend')) return 'friend';
        if (lower.includes('colleague')) return 'colleague';
        return 'other';
      };

      const verifiedEmail =
        formData.emailVerification.verifiedEmail ||
        formData.emailVerification.email ||
        formData.personal.email ||
        user?.email ||
        '';

      fd.append('legal_first_name', formData.personal.firstName || user?.first_name || '');
      if (formData.personal.middleName) fd.append('legal_middle_name', formData.personal.middleName);
      fd.append('legal_last_name', formData.personal.lastName || user?.last_name || '');
      if (formData.personal.suffix) fd.append('legal_suffix', formData.personal.suffix);
      if (formData.personal.dateOfBirth) fd.append('date_of_birth', formData.personal.dateOfBirth);
      fd.append('gender', mapGender(formData.personal.gender));
      fd.append('contact_phone', formData.personal.phone || '');
      fd.append('contact_email', verifiedEmail);
      if (formData.emailVerification.companyName) fd.append('company_name', formData.emailVerification.companyName);

      fd.append('province', formData.personal.address?.province || 'Metro Manila');
      fd.append('city', formData.personal.address?.city || formData.emergency?.preferredCity || 'Quezon City');
      fd.append('barangay', formData.personal.address?.barangay || 'South Triangle');
      if (formData.personal.address?.street) fd.append('street', formData.personal.address.street);
      if (formData.personal.address?.postalCode) fd.append('postal_code', formData.personal.address.postalCode);

      if (formData.identity.idNumber) {
        fd.append('gov_id_type', mapGovIdType(formData.identity.idType));
        fd.append('gov_id_number', formData.identity.idNumber);
        fd.append('gov_id_is_permanent', formData.identity.isPermanent ? '1' : '0');
        if (!formData.identity.isPermanent && formData.identity.expiryDate) {
          fd.append('gov_id_expires_on', formData.identity.expiryDate);
        }
      }

      const method = formData.deliveryMethod || 'motorcycle';
      fd.append('vehicle_type', method);

      if (method === 'motorcycle') {
        if (formData.vehicleInfo.motoBrand) fd.append('vehicle_brand', formData.vehicleInfo.motoBrand);
        if (formData.vehicleInfo.motoModel) fd.append('vehicle_model', formData.vehicleInfo.motoModel);
        if (formData.vehicleInfo.motoColor) fd.append('vehicle_color', formData.vehicleInfo.motoColor);
        if (formData.vehicleInfo.motoYear) fd.append('vehicle_year', String(formData.vehicleInfo.motoYear));
        if (formData.vehicleInfo.plateNumber) fd.append('plate_number', formData.vehicleInfo.plateNumber);
        if (formData.vehicleInfo.mvFileNumber) fd.append('mv_file_number', formData.vehicleInfo.mvFileNumber);
        fd.append('vehicle_ownership', mapOwnership(formData.vehicleInfo.ownership));
        if (formData.vehicleInfo.ownerName) fd.append('vehicle_owner_name', formData.vehicleInfo.ownerName);
        if (formData.vehicleInfo.ownerRelationship) fd.append('vehicle_owner_relationship', formData.vehicleInfo.ownerRelationship);
      } else if (method === 'bicycle') {
        fd.append('bicycle_type', mapBikeType(formData.vehicleInfo.bikeType));
        if (formData.vehicleInfo.bikeBrand) fd.append('vehicle_brand', formData.vehicleInfo.bikeBrand);
        if (formData.vehicleInfo.bikeModel) fd.append('vehicle_model', formData.vehicleInfo.bikeModel);
        if (formData.vehicleInfo.bikeColor) fd.append('vehicle_color', formData.vehicleInfo.bikeColor);
      } else if (method === 'e_bike') {
        if (formData.vehicleInfo.ebikeBrand) fd.append('vehicle_brand', formData.vehicleInfo.ebikeBrand);
        if (formData.vehicleInfo.ebikeModel) fd.append('vehicle_model', formData.vehicleInfo.ebikeModel);
        if (formData.vehicleInfo.ebikeColor) fd.append('vehicle_color', formData.vehicleInfo.ebikeColor);
        if (formData.vehicleInfo.ebikeWattage) fd.append('motor_wattage', formData.vehicleInfo.ebikeWattage);
      } else if (method === 'e_scooter') {
        if (formData.vehicleInfo.escooterBrand) fd.append('vehicle_brand', formData.vehicleInfo.escooterBrand);
        if (formData.vehicleInfo.escooterModel) fd.append('vehicle_model', formData.vehicleInfo.escooterModel);
        if (formData.vehicleInfo.escooterColor) fd.append('vehicle_color', formData.vehicleInfo.escooterColor);
      }

      if (formData.emergency.contactName) fd.append('emergency_contact_name', formData.emergency.contactName);
      if (formData.emergency.relationship) fd.append('emergency_contact_relationship', mapRelationship(formData.emergency.relationship));
      if (formData.emergency.phone) fd.append('emergency_contact_phone', formData.emergency.phone);
      if (formData.emergency.altPhone) fd.append('emergency_contact_alt_phone', formData.emergency.altPhone);
      fd.append('base_city', formData.emergency.preferredCity || formData.personal.address?.city || 'Quezon City');
      fd.append('base_province', formData.personal.address?.province || 'Metro Manila');
      if (formData.emergency.preferredBarangayHubs) fd.append('preferred_hubs', formData.emergency.preferredBarangayHubs);
      (formData.emergency.preferredShifts || []).forEach((s) => fd.append('preferred_shifts[]', s));
      (formData.emergency.availableDays || []).forEach((d) => fd.append('available_days[]', d));

      if (formData.payout?.accountNumber) {
        fd.append('payout_provider', formData.payout.provider || 'GCash');
        fd.append('payout_account_type', mapAccountTypeToEnum(formData.payout.accountType));
        fd.append('payout_account_holder_name', formData.payout.accountHolder || '');
        fd.append('payout_account_number', formData.payout.accountNumber);
      }
      fd.append('terms_accepted', '1');
      fd.append('terms_version', 'v1.0');

      const govIdFile = resolveUploadableFile(formData.identity.frontPhoto, 'government_id.jpg');
      if (govIdFile) fd.append('documents[government_id]', govIdFile);

      const selfieFile = resolveUploadableFile(formData.identity.selfiePhoto, 'selfie.jpg');
      if (selfieFile) fd.append('documents[selfie]', selfieFile);

      const vehiclePhotoFile = resolveUploadableFile(formData.vehicleInfo?.vehiclePhoto, `${method}_photo.jpg`);
      if (vehiclePhotoFile) {
        const photoCodeMap = {
          motorcycle: 'motorcycle_photo',
          bicycle: 'bicycle_photo',
          e_bike: 'ebike_photo',
          e_scooter: 'escooter_photo',
        };
        if (photoCodeMap[method]) {
          fd.append(`documents[${photoCodeMap[method]}]`, vehiclePhotoFile);
        }
      }

      Object.entries(formData.vehicleDocuments || {}).forEach(([docId, entry]) => {
        const file = resolveUploadableFile(entry, `${docId}.pdf`);
        if (file) fd.append(`documents[${docId}]`, file);
      });

      Object.entries(formData.clearanceDocuments || {}).forEach(([docId, entry]) => {
        const file = resolveUploadableFile(entry, `${docId}.pdf`);
        if (file) fd.append(`documents[${docId}]`, file);
      });

      if (formData.payout?.proofDocument) {
        const proofFile = resolveUploadableFile(formData.payout.proofDocument, 'bank_proof.pdf');
        if (proofFile) fd.append('documents[bank_proof]', proofFile);
      }

      const created = await applicationService.submitRiderApplication(fd);

      if (saveAddressToAccount && savedAddresses.length === 0 && hasAddressData(formData.personal?.address)) {
        addressService.addAddress({
          label: 'Home',
          province: formData.personal.address.province,
          city: formData.personal.address.city,
          barangay: formData.personal.address.barangay,
          street: formData.personal.address.street,
          postalCode: formData.personal.address.postalCode,
          notes: formData.personal.address.landmark || '',
          isDefault: true,
        }).catch(() => {});
      }

      clearRiderDraft(user?.id ?? user?.user_id ?? null);
      setIsDirty(false);

      const fullName = `${formData.personal.firstName} ${formData.personal.lastName}`.trim();
      setSubmittedData({
        referenceNumber: created?.reference_number,
        submissionDate: created?.submitted_at || new Date().toISOString(),
        applicantName: fullName,
        applicantEmail: created?.contact_email || verifiedEmail,
        deliveryMethod: formData.deliveryMethod,
      });

      window.scrollTo({ top: 0, behavior: 'smooth' });
    } catch (error) {
      const conflictRedirect = resolveRiderActiveApplicationConflictRedirect(error);
      if (conflictRedirect) {
        clearRiderDraft(user?.id ?? user?.user_id ?? null);
        setIsDirty(false);
        navigate(conflictRedirect.to, {
          replace: true,
          state: {
            notice: conflictRedirect.notice,
            existingApplicationId: conflictRedirect.existingApplicationId,
          },
        });
        return;
      }

      const fieldErrors = {};
      if (error?.errors && typeof error.errors === 'object') {
        Object.entries(error.errors).forEach(([key, msgs]) => {
          const firstMsg = Array.isArray(msgs) ? msgs[0] : String(msgs);
          if (firstMsg) {
            fieldErrors[key] = firstMsg;
            if (key.startsWith('documents.')) {
              fieldErrors[key.replace('documents.', '')] = firstMsg;
            }
          }
        });
      }
      const firstFieldMsg = Object.values(fieldErrors)[0];
      setValidationErrors((prev) => ({
        ...prev,
        ...fieldErrors,
        submit: firstFieldMsg || error?.message || 'Unable to submit rider application. Please review your details and try again.',
      }));
    } finally {
      submitInFlightRef.current = false;
      setSubmitting(false);
    }
  };

  // Exit button logic: exit immediately if clean, prompt 3-option modal if dirty
  const handleHeaderExit = () => {
    if (!isDirty) {
      navigate('/rider');
    } else {
      setExitModalOpen(true);
    }
  };

  // 3-Option Modal actions
  const handleSaveAndExit = async () => {
    const success = await saveDraftLocally();
    if (success) {
      setExitModalOpen(false);
      navigate('/rider');
    }
  };

  const handleExitWithoutSaving = () => {
    setExitModalOpen(false);
    navigate('/rider');
  };

  const handleCancelExit = () => {
    setExitModalOpen(false);
  };

  // Check if all essential previous steps are valid for review step
  const missingRequirements = getMissingRiderApplicationRequirements(formData);
  const areAllRequiredStepsValid = () => missingRequirements.length === 0;

  const hasVehicleDataEntered = Boolean(
    formData.vehicleInfo.motoBrand ||
    formData.vehicleInfo.bikeBrand ||
    formData.vehicleInfo.ebikeBrand ||
    formData.vehicleInfo.escooterBrand
  );

  return (
    <div className="rider-app-page">
      {/* Top Application Header */}
      <RiderApplicationHeader
        currentStep={currentStep}
        totalSteps={RIDER_APPLICATION_STEPS.length}
        onSaveDraft={saveDraftLocally}
        onExit={handleHeaderExit}
        isDraftSaved={isDraftSaved}
        savingDraft={savingDraft}
        lastSavedTime={lastSavedTime}
        saveError={saveError}
      />

      {/* Success Receipt View after Submission */}
      {submittedData ? (
        <ApplicationSuccess
          referenceNumber={submittedData.referenceNumber}
          submissionDate={submittedData.submissionDate}
          applicantName={submittedData.applicantName}
          applicantEmail={submittedData.applicantEmail}
          deliveryMethod={submittedData.deliveryMethod}
          onResetApplication={() => {
            setSubmittedData(null);
            setCurrentStep(1);
          }}
        />
      ) : (
        <>
          {/* Stepper Progress Bar */}
          <RiderApplicationProgress
            currentStep={currentStep}
            completedSteps={completedSteps}
            onStepClick={handleDirectStepJump}
          />

          {/* Main Form Body */}
          <main className="wizard-main-content">
            {existingActiveApp && (
              <div
                role="status"
                style={{
                  marginBottom: '16px',
                  padding: '12px 16px',
                  borderRadius: '10px',
                  background: '#eff6ff',
                  border: '1px solid #bfdbfe',
                  color: '#1e3a8a',
                  fontSize: '14px',
                  display: 'flex',
                  alignItems: 'center',
                  justifyContent: 'space-between',
                  gap: '12px',
                  flexWrap: 'wrap',
                }}
              >
                <span>
                  You already have an active or approved rider application (
                  <strong>{existingActiveApp.reference_number || `#${existingActiveApp.rider_application_id}`}</strong>
                  ).
                </span>
                <Link
                  to="/rider-application/status"
                  style={{ color: '#1d4ed8', fontWeight: 700, textDecoration: 'underline' }}
                >
                  View Application Status
                </Link>
              </div>
            )}
            <div className="wizard-step-body animate-step-in" key={currentStep}>
              {currentStep === 1 && (
                <div className="wizard-step-container">
                  <div className="wizard-step-header">
                    <h2 className="wizard-step-heading">Personal &amp; Vehicle Information</h2>
                    <p className="wizard-step-subheading">
                      Your verified SALO account email ({user?.email || formData.emailVerification?.email}) will be used automatically — no extra OTP needed.
                    </p>
                  </div>

                  <div className="wizard-form-grid" style={{ marginBottom: 24 }}>
                    <div className="grid-cols-2">
                      <Input
                        id="rider-first-name"
                        label="First Name"
                        value={formData.personal.firstName || ''}
                        onChange={(e) => handlePersonalChange({ ...formData.personal, firstName: e.target.value })}
                        error={validationErrors.firstName}
                        required
                      />
                      <Input
                        id="rider-last-name"
                        label="Last Name"
                        value={formData.personal.lastName || ''}
                        onChange={(e) => handlePersonalChange({ ...formData.personal, lastName: e.target.value })}
                        error={validationErrors.lastName}
                        required
                      />
                    </div>
                    <div className="grid-cols-2">
                      <Input
                        id="rider-phone"
                        type="tel"
                        label="Mobile Contact Number"
                        placeholder="e.g. 0917-123-4567"
                        value={formData.personal.phone || ''}
                        onChange={(e) => handlePersonalChange({ ...formData.personal, phone: e.target.value })}
                        error={validationErrors.phone}
                        required
                      />
                      <Input
                        id="rider-city"
                        label="City / Delivery Area"
                        placeholder="e.g. Quezon City"
                        value={formData.emergency.preferredCity || formData.personal.address?.city || ''}
                        onChange={(e) => handleEmergencyChange({ ...formData.emergency, preferredCity: e.target.value })}
                        required
                      />
                    </div>
                  </div>

                  <DeliveryMethodStep
                    selectedMethod={formData.deliveryMethod}
                    hasExistingVehicleData={hasVehicleDataEntered}
                    onSelectMethod={handleSelectDeliveryMethod}
                  />

                  {formData.deliveryMethod === 'motorcycle' && (
                    <div className="wizard-form-grid" style={{ marginTop: 24 }}>
                      <div className="grid-cols-2">
                        <Input
                          id="rider-moto-brand"
                          label="Motorcycle Brand / Model (Optional)"
                          placeholder="e.g. Honda Click 125i"
                          value={formData.vehicleInfo.motoBrand || ''}
                          onChange={(e) => handleVehicleInfoChange({ ...formData.vehicleInfo, motoBrand: e.target.value })}
                        />
                        <Input
                          id="rider-plate-number"
                          label="License Plate Number"
                          placeholder="e.g. 123ABC"
                          value={formData.vehicleInfo.plateNumber || ''}
                          onChange={(e) => handleVehicleInfoChange({ ...formData.vehicleInfo, plateNumber: e.target.value })}
                          error={validationErrors.plateNumber}
                          required
                        />
                      </div>
                    </div>
                  )}
                </div>
              )}

              {currentStep === 2 && (
                <div className="wizard-step-container">
                  <div className="wizard-step-header">
                    <h2 className="wizard-step-heading">Required Documents</h2>
                    <p className="wizard-step-subheading">
                      Upload clear photos or PDFs of your required identification and vehicle documents.
                    </p>
                  </div>

                  <div className="wizard-doc-cards-grid">
                    <RiderDocumentUploadCard
                      docConfig={{ ...RIDER_DOC_CATALOG[RIDER_DOC_TYPES.GOV_ID], required: true }}
                      currentDoc={formData.identity?.frontPhoto || null}
                      onUpload={(docId, fileData) => handleIdentityChange({ ...formData.identity, frontPhoto: fileData })}
                      onRemove={() => handleIdentityChange({ ...formData.identity, frontPhoto: null })}
                      error={validationErrors[RIDER_DOC_TYPES.GOV_ID]}
                    />

                    {getVehicleDocuments(formData.deliveryMethod).map((doc) => (
                      <RiderDocumentUploadCard
                        key={doc.id}
                        docConfig={doc}
                        currentDoc={formData.vehicleDocuments?.[doc.id] || null}
                        onUpload={handleVehicleDocumentUpload}
                        onRemove={handleVehicleDocumentRemove}
                        error={validationErrors[doc.id]}
                      />
                    ))}

                    <RiderDocumentUploadCard
                      docConfig={{
                        ...RIDER_DOC_CATALOG[RIDER_DOC_TYPES.SELFIE_PHOTO],
                        title: 'Profile Photo (Optional)',
                        description: 'Optional clear headshot for your rider profile.',
                        required: false,
                      }}
                      currentDoc={formData.identity?.selfiePhoto || null}
                      onUpload={(docId, fileData) => handleIdentityChange({ ...formData.identity, selfiePhoto: fileData })}
                      onRemove={() => handleIdentityChange({ ...formData.identity, selfiePhoto: null })}
                    />
                  </div>
                </div>
              )}

              {currentStep === 3 && (
                <RiderAgreementStep
                  applicationData={formData}
                  onNavigateToStep={handleDirectStepJump}
                  onDeclarationChange={handleDeclarationChange}
                  onSubmitApplication={handleSubmitApplication}
                  submitting={submitting}
                  allRequiredValid={areAllRequiredStepsValid()}
                  missingRequirements={missingRequirements}
                  errors={validationErrors}
                />
              )}

              {validationErrors.submit && (
                <div className="wizard-error-banner" role="alert" style={{ marginTop: 16, padding: '12px 16px', borderRadius: 10, background: '#fef2f2', color: '#b91c1c', border: '1px solid #fecaca' }}>
                  {validationErrors.submit}
                </div>
              )}

              {/* Wizard Footer Navigation (Steps 1–2) */}
              {currentStep < 3 && (
                <div className="wizard-step-footer">
                  <Button
                    type="button"
                    variant="outline"
                    onClick={handlePrevStep}
                    disabled={currentStep === 1}
                  >
                    ← Back
                  </Button>
                  <Button
                    type="button"
                    variant="primary"
                    onClick={handleNextStep}
                  >
                    Continue →
                  </Button>
                </div>
              )}
            </div>
          </main>
        </>
      )}

      {/* 3-Option Confirmation Modal Before Leaving Unsaved Application */}
      <ExitConfirmModal
        isOpen={exitModalOpen}
        onClose={handleCancelExit}
        onSaveAndExit={handleSaveAndExit}
        onExitWithoutSaving={handleExitWithoutSaving}
        isSaving={savingDraft}
      />
    </div>
  );
}
