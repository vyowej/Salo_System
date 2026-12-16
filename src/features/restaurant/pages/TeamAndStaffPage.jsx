import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import Badge from '../../../components/common/Badge';
import Button from '../../../components/common/Button';
import { Card, CardBody } from '../../../components/common/Card';
import ConfirmDialog from '../../../components/common/ConfirmDialog';
import { StateView } from '../../../components/feedback';
import OwnerLayout from '../../../layouts/OwnerLayout';
import staffInvitationService, { STAFF_POSITIONS } from '../../../services/staffInvitationService';
import { formatDateTimeManila } from '../../../utils/format';
import { useRestaurantAccess } from '../access/useRestaurantAccess';
import AddBranchModal from '../components/AddBranchModal';
import { BRANCH_WORKSPACE_COPY } from '../content/branchContent';
import { TEAM_STAFF_COPY } from '../content/teamContent';
import { getBranchPermitMeta } from '../utils/branchWorkspaceUtils';
import './team/TeamAndStaffPage.css';

const STAFF_STATUS_BADGE = {
  pending: { label: 'Pending', variant: 'info' },
  accepted: { label: 'Active', variant: 'completed' },
  active: { label: 'Active', variant: 'completed' },
  declined: { label: 'Declined', variant: 'default' },
  cancelled: { label: 'Cancelled', variant: 'default' },
  expired: { label: 'Expired', variant: 'default' },
  inactive: { label: 'Inactive', variant: 'default' },
};

const normalizeLegacyStaffPosition = (position) => {
  if (position === 'Order Handler') return 'Order Staff';
  if (position === 'Reservation Handler') return 'Reservation Staff';
  return position;
};

export default function TeamAndStaffPage() {
  const access = useRestaurantAccess();
  const selectedRestaurant = access.selectedRestaurant;
  const restaurantId = selectedRestaurant?.id ? Number(selectedRestaurant.id) : null;
  const selectedBranchLabel = selectedRestaurant?.displayName || selectedRestaurant?.name || '';
  const isOwner = Boolean(access.isOwner);
  const isActiveRestaurant = selectedRestaurant?.status === 'active';
  const hasMultipleBranches = Boolean(access.hasMultipleBranches || access.restaurants.length > 1);

  const availablePositions = useMemo(() => {
    const serverPositions = access.user?.staff_positions;
    const positions = Array.isArray(serverPositions) && serverPositions.length > 0
      ? serverPositions
      : STAFF_POSITIONS;
    return positions.filter(
      (position) => position !== 'Order Handler' && position !== 'Reservation Handler',
    );
  }, [access.user?.staff_positions]);

  const [allBranches, setAllBranches] = useState(false);
  const [activeSection, setActiveSection] = useState('all');
  const [addBranchOpen, setAddBranchOpen] = useState(false);
  const [branchFeedback, setBranchFeedback] = useState('');
  const [staff, setStaff] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);

  const [identifier, setIdentifier] = useState('');
  const [selectedCandidate, setSelectedCandidate] = useState(null);
  const [candidates, setCandidates] = useState([]);
  const [candidatesLoading, setCandidatesLoading] = useState(false);
  const [candidatesOpen, setCandidatesOpen] = useState(false);
  const [candidatesError, setCandidatesError] = useState('');
  const [staffPosition, setStaffPosition] = useState(() => availablePositions[1] || availablePositions[0] || '');
  const [note, setNote] = useState('');
  const [sending, setSending] = useState(false);
  const [feedback, setFeedback] = useState(null);
  const pickerRef = useRef(null);
  const searchSeqRef = useRef(0);

  const [cancelTarget, setCancelTarget] = useState(null);
  const [cancellingId, setCancellingId] = useState(null);
  const [removeTarget, setRemoveTarget] = useState(null);
  const [removingId, setRemovingId] = useState(null);
  const [editingPositions, setEditingPositions] = useState({});
  const [updatingId, setUpdatingId] = useState(null);

  const loadStaff = useCallback(async () => {
    if (!restaurantId || !isOwner || !isActiveRestaurant) {
      setLoading(false);
      return;
    }

    setLoading(true);
    setError(null);
    try {
      const result = await staffInvitationService.getRestaurantStaff(restaurantId, { allBranches });
      setStaff(result.staff);
    } catch (err) {
      setError(err instanceof Error ? err : new Error(TEAM_STAFF_COPY.loadErrorFallback));
    } finally {
      setLoading(false);
    }
  }, [restaurantId, isOwner, isActiveRestaurant, allBranches]);

  useEffect(() => {
    loadStaff();
  }, [loadStaff]);

  useEffect(() => {
    const handleOutsideClick = (event) => {
      if (pickerRef.current && !pickerRef.current.contains(event.target)) {
        setCandidatesOpen(false);
      }
    };
    document.addEventListener('mousedown', handleOutsideClick);
    return () => document.removeEventListener('mousedown', handleOutsideClick);
  }, []);

  useEffect(() => {
    const cleanQuery = identifier.trim();
    if (!restaurantId || !isOwner || !isActiveRestaurant || cleanQuery.length < 2) {
      setCandidates([]);
      setCandidatesLoading(false);
      setCandidatesError('');
      return undefined;
    }

    if (selectedCandidate && cleanQuery.toLowerCase() === selectedCandidate.username.toLowerCase()) {
      setCandidatesLoading(false);
      return undefined;
    }

    const reqSeq = ++searchSeqRef.current;
    const controller = new AbortController();
    setCandidatesLoading(true);
    setCandidatesError('');

    const timer = window.setTimeout(async () => {
      try {
        const list = await staffInvitationService.searchStaffCandidates({
          query: cleanQuery,
          restaurantId,
          signal: controller.signal,
        });
        if (reqSeq !== searchSeqRef.current) return;
        setCandidates(list);
        setCandidatesOpen(true);
      } catch (err) {
        if (err?.name === 'AbortError' || reqSeq !== searchSeqRef.current) return;
        setCandidates([]);
        setCandidatesError(err?.message || 'Unable to search users right now.');
      } finally {
        if (reqSeq === searchSeqRef.current) {
          setCandidatesLoading(false);
        }
      }
    }, 250);

    return () => {
      window.clearTimeout(timer);
      controller.abort();
    };
  }, [identifier, restaurantId, isOwner, isActiveRestaurant, selectedCandidate]);

  const handleIdentifierChange = (value) => {
    setIdentifier(value);
    if (selectedCandidate && value.trim().toLowerCase() !== selectedCandidate.username.toLowerCase()) {
      setSelectedCandidate(null);
    }
    if (value.trim().length >= 2) {
      setCandidatesOpen(true);
    } else {
      setCandidatesOpen(false);
      setCandidates([]);
    }
  };

  const handleSelectCandidate = (candidate) => {
    if (!candidate?.can_invite) return;
    setSelectedCandidate(candidate);
    setIdentifier(candidate.username);
    setCandidatesOpen(false);
    setCandidatesError('');
  };

  const handleInviteSubmit = async (event) => {
    event.preventDefault();
    if (sending || !restaurantId) return;

    const cleanIdentifier = (selectedCandidate?.username || identifier).trim();
    if (!cleanIdentifier) {
      setFeedback({ tone: 'error', message: TEAM_STAFF_COPY.identifierRequiredError });
      return;
    }

    setSending(true);
    setFeedback(null);
    try {
      const result = await staffInvitationService.sendStaffInvitation({
        restaurant_id: restaurantId,
        identifier: cleanIdentifier,
        staff_position: staffPosition,
        note,
      });
      setFeedback({ tone: 'success', message: result.message });
      setIdentifier('');
      setSelectedCandidate(null);
      setCandidates([]);
      setCandidatesOpen(false);
      setNote('');
      await loadStaff();
    } catch (err) {
      const firstValidationError = err?.errors
        ? Object.values(err.errors).flat()[0]
        : null;
      setFeedback({
        tone: 'error',
        message: firstValidationError || err?.message || TEAM_STAFF_COPY.inviteFallbackError,
      });
    } finally {
      setSending(false);
    }
  };

  const handleConfirmCancel = async () => {
    const target = cancelTarget;
    setCancelTarget(null);
    if (!target || cancellingId !== null) return;

    setCancellingId(target.id);
    setFeedback(null);
    try {
      await staffInvitationService.cancelStaffInvitation(target.id);
      setFeedback({
        tone: 'info',
        message: TEAM_STAFF_COPY.cancelSuccess(target.first_name || target.username),
      });
      await loadStaff();
    } catch (err) {
      setFeedback({
        tone: 'error',
        message: err?.message || TEAM_STAFF_COPY.cancelFallbackError,
      });
      await loadStaff();
    } finally {
      setCancellingId(null);
    }
  };

  const handleUpdatePosition = async (member) => {
    const nextPosition = editingPositions[member.id] ?? member.staff_position;
    if (!nextPosition || nextPosition === member.staff_position || updatingId !== null) return;

    setUpdatingId(member.id);
    setFeedback(null);
    try {
      await staffInvitationService.updateStaffPosition(member.id, nextPosition);
      setFeedback({
        tone: 'success',
        message: TEAM_STAFF_COPY.updatePositionSuccess(member.first_name || member.username, nextPosition),
      });
      await loadStaff();
    } catch (err) {
      setFeedback({
        tone: 'error',
        message: err?.message || TEAM_STAFF_COPY.updatePositionError,
      });
    } finally {
      setUpdatingId(null);
    }
  };

  const handleConfirmRemove = async () => {
    const target = removeTarget;
    setRemoveTarget(null);
    if (!target || removingId !== null) return;

    setRemovingId(target.id);
    setFeedback(null);
    try {
      await staffInvitationService.removeStaffMember(target.id);
      setFeedback({
        tone: 'info',
        message: TEAM_STAFF_COPY.removeSuccess(
          target.first_name || target.username,
          target.display_name || selectedBranchLabel,
        ),
      });
      await loadStaff();
    } catch (err) {
      setFeedback({
        tone: 'error',
        message: err?.message || TEAM_STAFF_COPY.removeFallbackError,
      });
      await loadStaff();
    } finally {
      setRemovingId(null);
    }
  };

  return (
    <OwnerLayout>
      <div className="team-page" style={{ padding: 'var(--space-4) 0' }}>
        {!isOwner ? (
          <StateView
            state="empty"
            title={TEAM_STAFF_COPY.ownerRequiredTitle}
            description={TEAM_STAFF_COPY.ownerRequiredDescription}
          />
        ) : !isActiveRestaurant ? (
          <StateView
            state="empty"
            title={TEAM_STAFF_COPY.inactiveTitle}
            description={TEAM_STAFF_COPY.inactiveDescription}
          />
        ) : (
          <>
            <div className="manage-restaurant-header">
              <div>
                <p className="team-eyebrow">MANAGE RESTAURANT</p>
                <h1 className="manage-restaurant-title">Branches &amp; Team</h1>
                <p className="manage-restaurant-sub">
                  Switch between branches, add new locations, and manage your staff invitations.
                </p>
              </div>
              <div className="manage-restaurant-actions">
                <div className="manage-restaurant-pills" role="tablist" aria-label="Manage restaurant sections">
                  <button
                    type="button"
                    role="tab"
                    aria-selected={activeSection === 'all'}
                    className={`manage-pill ${activeSection === 'all' ? 'is-active' : ''}`.trim()}
                    onClick={() => setActiveSection('all')}
                  >
                    All
                  </button>
                  <button
                    type="button"
                    role="tab"
                    aria-selected={activeSection === 'branches'}
                    className={`manage-pill ${activeSection === 'branches' ? 'is-active' : ''}`.trim()}
                    onClick={() => setActiveSection('branches')}
                  >
                    Branches ({access.restaurants.length})
                  </button>
                  <button
                    type="button"
                    role="tab"
                    aria-selected={activeSection === 'team'}
                    className={`manage-pill ${activeSection === 'team' ? 'is-active' : ''}`.trim()}
                    onClick={() => setActiveSection('team')}
                  >
                    Team ({staff.length})
                  </button>
                </div>
                <Button variant="primary" size="sm" onClick={() => setAddBranchOpen(true)}>
                  + Add a New Branch
                </Button>
              </div>
            </div>

            {branchFeedback && (
              <div className="manage-branch-notice" role="status">
                <span>{branchFeedback}</span>
                <button type="button" onClick={() => setBranchFeedback('')} aria-label="Dismiss notice">×</button>
              </div>
            )}

            {(activeSection === 'all' || activeSection === 'branches') && (
              <section className="manage-branches-section" aria-label="Restaurant branches">
                <div className="manage-branches-grid">
                  {access.restaurants.map((branch) => {
                    const isCurrent = branch.id === access.selectedRestaurantId;
                    const permitMeta = !branch.isMainBranch && branch.permitStatus
                      ? getBranchPermitMeta(branch.permitStatus)
                      : null;

                    return (
                      <Card key={branch.id} className={`manage-branch-card ${isCurrent ? 'is-current' : ''}`.trim()}>
                        <div className="manage-branch-card-top">
                          <div>
                            <div className="manage-branch-title-row">
                              <strong>{branch.branchName || branch.displayName || branch.name}</strong>
                              {branch.isMainBranch && <Badge variant="default" size="sm">Main</Badge>}
                            </div>
                            <p className="manage-branch-addr">
                              {branch.shortAddress || branch.displayName || branch.name}
                            </p>
                          </div>
                          <div className="manage-branch-badges">
                            <Badge variant={branch.status === 'active' ? 'completed' : 'warning'} size="sm">
                              {branch.status || 'active'}
                            </Badge>
                            {permitMeta && (
                              <Badge variant={permitMeta.variant} size="sm">
                                {permitMeta.label}
                              </Badge>
                            )}
                          </div>
                        </div>
                        <div className="manage-branch-card-foot">
                          {isCurrent ? (
                            <span className="manage-branch-current-label">Active branch</span>
                          ) : (
                            <Button
                              variant="outline"
                              size="sm"
                              onClick={() => access.selectRestaurant(branch.id)}
                            >
                              Switch to branch
                            </Button>
                          )}
                        </div>
                      </Card>
                    );
                  })}
                </div>
              </section>
            )}

            {(activeSection === 'all' || activeSection === 'team') && (
              <>
            {feedback && (
              <div
                role="status"
                aria-live="polite"
                style={{
                  marginBottom: 'var(--space-4)',
                  padding: '12px 16px',
                  borderRadius: 'var(--radius-md)',
                  border: '1px solid var(--border-primary)',
                  background: feedback.tone === 'error' ? 'var(--danger-subtle, #fdecea)' : 'var(--surface-secondary)',
                  color: 'var(--text-primary)',
                }}
              >
                {feedback.message}
              </div>
            )}

            <Card className="team-invite-card">
              <CardBody>
                <form onSubmit={handleInviteSubmit} className="team-invite-form">
                  <div className="team-invite-header">
                    <div>
                      <h2>{TEAM_STAFF_COPY.inviteTitle}</h2>
                      <p>{TEAM_STAFF_COPY.inviteSubtitle}</p>
                    </div>
                    {selectedBranchLabel && (
                      <Badge variant="info" size="sm">
                        {TEAM_STAFF_COPY.targetBranchPrefix} {selectedBranchLabel}
                      </Badge>
                    )}
                  </div>

                  <div className="team-invite-grid">
                    <div className="team-identifier-picker" ref={pickerRef}>
                      <label className="team-field">
                        <span>{TEAM_STAFF_COPY.identifierLabel}</span>
                        <input
                          type="text"
                          value={identifier}
                          autoComplete="off"
                          aria-autocomplete="list"
                          aria-expanded={candidatesOpen}
                          onFocus={() => {
                            if (identifier.trim().length >= 2 && !selectedCandidate) {
                              setCandidatesOpen(true);
                            }
                          }}
                          onKeyDown={(e) => {
                            if (e.key === 'Escape') {
                              setCandidatesOpen(false);
                            }
                          }}
                          onChange={(e) => handleIdentifierChange(e.target.value)}
                          placeholder={TEAM_STAFF_COPY.identifierPlaceholder}
                          disabled={sending}
                          required
                        />
                      </label>

                      {selectedCandidate && (
                        <div className="team-candidate-selected">
                          <span>
                            <strong>{selectedCandidate.full_name}</strong> (@{selectedCandidate.username}
                            {selectedCandidate.email_masked ? ` · ${selectedCandidate.email_masked}` : ''})
                          </span>
                          <button
                            type="button"
                            onClick={() => {
                              setSelectedCandidate(null);
                              setIdentifier('');
                              setCandidates([]);
                            }}
                          >
                            {TEAM_STAFF_COPY.candidateClearLabel}
                          </button>
                        </div>
                      )}

                      {candidatesOpen && identifier.trim().length >= 2 && !selectedCandidate && (
                        <div className="team-candidate-dropdown" role="listbox" aria-label="Matching SALO users">
                          {candidatesLoading ? (
                            <div className="team-candidate-status">{TEAM_STAFF_COPY.candidatesLoadingLabel}</div>
                          ) : candidatesError ? (
                            <div className="team-candidate-status" role="alert">{candidatesError}</div>
                          ) : candidates.length === 0 ? (
                            <div className="team-candidate-status">{TEAM_STAFF_COPY.candidatesEmptyLabel}</div>
                          ) : (
                            candidates.map((candidate) => (
                              <button
                                key={candidate.user_id}
                                type="button"
                                role="option"
                                aria-selected={false}
                                className="team-candidate-option"
                                disabled={!candidate.can_invite}
                                onClick={() => handleSelectCandidate(candidate)}
                              >
                                <span className="team-candidate-option__meta">
                                  <strong>{candidate.full_name}</strong>
                                  <small>
                                    @{candidate.username}
                                    {candidate.email_masked ? ` · ${candidate.email_masked}` : ''}
                                  </small>
                                </span>
                                {candidate.branch_status === 'active' ? (
                                  <Badge variant="completed" size="sm">{TEAM_STAFF_COPY.candidateAlreadyActiveLabel}</Badge>
                                ) : candidate.branch_status === 'pending' ? (
                                  <Badge variant="info" size="sm">{TEAM_STAFF_COPY.candidateAlreadyPendingLabel}</Badge>
                                ) : (
                                  <span className="team-select-indicator">Select</span>
                                )}
                              </button>
                            ))
                          )}
                        </div>
                      )}
                    </div>

                    <label className="team-field">
                      <span>{TEAM_STAFF_COPY.positionLabel}</span>
                      <select
                        value={staffPosition}
                        onChange={(e) => setStaffPosition(e.target.value)}
                        disabled={sending}
                      >
                        {availablePositions.map((pos) => (
                          <option key={pos} value={pos}>{pos}</option>
                        ))}
                      </select>
                    </label>

                    <label className="team-field">
                      <span>{TEAM_STAFF_COPY.noteLabel}</span>
                      <input
                        type="text"
                        value={note}
                        onChange={(e) => setNote(e.target.value)}
                        placeholder={TEAM_STAFF_COPY.notePlaceholder}
                        maxLength={500}
                        disabled={sending}
                      />
                    </label>
                  </div>

                  <div className="team-invite-footer">
                    <Button type="submit" variant="primary" size="sm" disabled={sending}>
                      {sending ? TEAM_STAFF_COPY.sendingButton : TEAM_STAFF_COPY.sendButton}
                    </Button>
                  </div>
                </form>
              </CardBody>
            </Card>

            {hasMultipleBranches && (
              <div
                style={{
                  display: 'flex',
                  justifyContent: 'space-between',
                  alignItems: 'center',
                  gap: 12,
                  marginBottom: 'var(--space-3)',
                  flexWrap: 'wrap',
                }}
              >
                <span style={{ fontSize: 'var(--font-size-sm)', color: 'var(--text-secondary)' }}>
                  {allBranches ? TEAM_STAFF_COPY.allBranchesViewLabel : selectedBranchLabel}
                </span>
                <div style={{ display: 'flex', gap: 8 }}>
                  <Button
                    type="button"
                    size="sm"
                    variant={!allBranches ? 'primary' : 'outline'}
                    onClick={() => setAllBranches(false)}
                  >
                    {TEAM_STAFF_COPY.selectedBranchViewLabel}
                  </Button>
                  <Button
                    type="button"
                    size="sm"
                    variant={allBranches ? 'primary' : 'outline'}
                    onClick={() => setAllBranches(true)}
                  >
                    {TEAM_STAFF_COPY.allBranchesViewLabel}
                  </Button>
                </div>
              </div>
            )}

            {loading && staff.length === 0 ? (
              <StateView state="loading" title={TEAM_STAFF_COPY.loadingTitle} />
            ) : error ? (
              <StateView
                state="error"
                title={TEAM_STAFF_COPY.loadErrorTitle}
                description={error.message || TEAM_STAFF_COPY.loadErrorFallback}
                action={(
                  <Button variant="primary" size="sm" onClick={() => loadStaff()}>
                    {TEAM_STAFF_COPY.retryButton}
                  </Button>
                )}
              />
            ) : staff.length === 0 ? (
              <StateView
                state="empty"
                title={TEAM_STAFF_COPY.emptyTitle}
                description={allBranches ? TEAM_STAFF_COPY.emptyAllBranchesDescription : TEAM_STAFF_COPY.emptyDescription}
              />
            ) : (
              <div style={{ display: 'grid', gap: 'var(--space-3)' }}>
                {staff.map((member) => {
                  const badge = STAFF_STATUS_BADGE[member.status] || {
                    label: member.status,
                    variant: 'default',
                  };
                  const isPending = member.status === 'pending';
                  const isActiveMember = member.status === 'accepted' || member.status === 'active';
                  const canMutateRow = !allBranches || member.restaurant_id === restaurantId;
                  const fullName = `${member.first_name} ${member.last_name}`.trim() || member.username;
                  const draftPosition = normalizeLegacyStaffPosition(
                    editingPositions[member.id] ?? member.staff_position,
                  );

                  return (
                    <Card key={member.id}>
                      <CardBody>
                        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', gap: 12, flexWrap: 'wrap' }}>
                        <div>
                          <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
                            <strong>{fullName}</strong>
                            <span style={{ fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)' }}>
                              @{member.username}
                            </span>
                            <Badge variant={badge.variant} size="sm">{badge.label}</Badge>
                            {allBranches && (member.display_name || member.branch_name) && (
                              <Badge variant="default" size="sm">
                                {TEAM_STAFF_COPY.branchColumnLabel}: {member.branch_name || member.display_name}
                              </Badge>
                            )}
                          </div>
                          <p style={{ margin: '4px 0 0', fontSize: 'var(--font-size-sm)', color: 'var(--text-secondary)' }}>
                            Position: <strong>{member.staff_position}</strong>
                            {member.invited_at ? ` · Invited ${formatDateTimeManila(member.invited_at)}` : ''}
                            {isPending && member.expires_at ? ` · Expires ${formatDateTimeManila(member.expires_at)}` : ''}
                            {member.joined_at ? ` · Joined ${formatDateTimeManila(member.joined_at)}` : ''}
                          </p>
                          {member.invitation_note && (
                            <p style={{ margin: '4px 0 0', fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)' }}>
                              Note: {member.invitation_note}
                            </p>
                          )}
                        </div>

                        {canMutateRow && (isPending || isActiveMember) && (
                          <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
                            <select
                              aria-label={`${TEAM_STAFF_COPY.positionLabel} for ${fullName}`}
                              value={draftPosition}
                              disabled={updatingId === member.id}
                              onChange={(e) => setEditingPositions((prev) => ({ ...prev, [member.id]: e.target.value }))}
                              style={{ padding: '4px 8px', borderRadius: 6, border: '1px solid var(--border-primary)' }}
                            >
                              {availablePositions.map((pos) => (
                                <option key={pos} value={pos}>{pos}</option>
                              ))}
                            </select>
                            {draftPosition !== member.staff_position && (
                              <Button
                                variant="outline"
                                size="sm"
                                disabled={updatingId === member.id}
                                onClick={() => handleUpdatePosition(member)}
                              >
                                {updatingId === member.id
                                  ? TEAM_STAFF_COPY.updatingPositionButton
                                  : TEAM_STAFF_COPY.updatePositionButton}
                              </Button>
                            )}
                            {isPending && (
                              <Button
                                variant="outline"
                                size="sm"
                                disabled={cancellingId === member.id}
                                onClick={() => setCancelTarget(member)}
                              >
                                {cancellingId === member.id
                                  ? TEAM_STAFF_COPY.cancellingButton
                                  : TEAM_STAFF_COPY.cancelButton}
                              </Button>
                            )}
                            {isActiveMember && (
                              <Button
                                variant="outline"
                                size="sm"
                                disabled={removingId === member.id}
                                onClick={() => setRemoveTarget(member)}
                              >
                                {removingId === member.id
                                  ? TEAM_STAFF_COPY.removingButton
                                  : TEAM_STAFF_COPY.removeButton}
                              </Button>
                            )}
                          </div>
                        )}
                        </div>
                      </CardBody>
                    </Card>
                  );
                })}
              </div>
            )}
              </>
            )}
          </>
        )}
      </div>

      <AddBranchModal
        open={addBranchOpen}
        onClose={() => setAddBranchOpen(false)}
        onCreated={() => setBranchFeedback(BRANCH_WORKSPACE_COPY.addBranchSuccessNote)}
      />

      <ConfirmDialog
        open={Boolean(cancelTarget)}
        title={TEAM_STAFF_COPY.cancelDialogTitle}
        message={cancelTarget ? TEAM_STAFF_COPY.cancelDialogMessage(cancelTarget.staff_position, cancelTarget.username) : ''}
        confirmLabel={TEAM_STAFF_COPY.cancelDialogConfirm}
        cancelLabel={TEAM_STAFF_COPY.cancelDialogKeep}
        onClose={() => setCancelTarget(null)}
        onConfirm={handleConfirmCancel}
      />

      <ConfirmDialog
        open={Boolean(removeTarget)}
        title={TEAM_STAFF_COPY.removeDialogTitle}
        message={
          removeTarget
            ? TEAM_STAFF_COPY.removeDialogMessage(
                `${removeTarget.first_name} ${removeTarget.last_name}`.trim() || removeTarget.username,
                removeTarget.username,
                removeTarget.display_name || selectedBranchLabel,
              )
            : ''
        }
        confirmLabel={TEAM_STAFF_COPY.removeDialogConfirm}
        cancelLabel={TEAM_STAFF_COPY.removeDialogCancel}
        onClose={() => setRemoveTarget(null)}
        onConfirm={handleConfirmRemove}
      />
    </OwnerLayout>
  );
}
