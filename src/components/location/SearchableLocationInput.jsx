import { useEffect, useId, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { scrollFieldIntoView, useAnchoredDropdown } from '../../hooks/useAnchoredDropdown';
import { filterAndRankLocationItems } from '../../services/locationApiService';

/**
 * Searchable combobox input for Philippine administrative locations and streets.
 * Provides instant 1-letter type-ahead suggestions while allowing manual entry.
 */
export default function SearchableLocationInput({
  id: externalId = '',
  label,
  required = false,
  value = '',
  placeholder = 'Type to search…',
  disabled = false,
  error = '',
  hint = '',
  className = '',
  emptyMessage = 'No matching suggestions. You can keep typing to enter manually.',
  fetchSuggestions,
  onSelect,
  onChangeText,
}) {
  const generatedId = useId();
  const inputId = externalId || generatedId;
  const listId = useId();
  const wrapRef = useRef(null);
  const inputWrapRef = useRef(null);
  const listRef = useRef(null);

  const [open, setOpen] = useState(false);
  const [loading, setLoading] = useState(false);
  const [suggestions, setSuggestions] = useState([]);
  const [activeIndex, setActiveIndex] = useState(-1);

  // Instant 0ms client-side filtering on the first keystroke while fresh results resolve
  const visibleSuggestions = useMemo(() => {
    if (!value.trim() || suggestions.length === 0) {
      return suggestions;
    }
    return filterAndRankLocationItems(suggestions, value, 50, false);
  }, [suggestions, value]);

  const dropdownStyle = useAnchoredDropdown({
    open: open && !disabled,
    anchorRef: inputWrapRef,
    itemCount: visibleSuggestions.length,
  });

  useEffect(() => {
    const handleOutside = (event) => {
      const inWrap = wrapRef.current?.contains(event.target);
      const inList = listRef.current?.contains(event.target);
      if (!inWrap && !inList) {
        setOpen(false);
        setActiveIndex(-1);
      }
    };
    document.addEventListener('mousedown', handleOutside);
    document.addEventListener('touchstart', handleOutside, { passive: true });
    return () => {
      document.removeEventListener('mousedown', handleOutside);
      document.removeEventListener('touchstart', handleOutside);
    };
  }, []);

  useEffect(() => {
    if (!open || disabled || typeof fetchSuggestions !== 'function') {
      return undefined;
    }

    let cancelled = false;
    const delayMs = value.trim().length <= 1 ? 0 : 40;
    const timer = setTimeout(async () => {
      setLoading(true);
      try {
        const results = await fetchSuggestions(value);
        if (!cancelled) {
          const list = Array.isArray(results) ? results : [];
          setSuggestions(list);
          setActiveIndex(list.length > 0 && value.trim().length > 0 ? 0 : -1);
        }
      } catch {
        if (!cancelled) setSuggestions([]);
      } finally {
        if (!cancelled) setLoading(false);
      }
    }, delayMs);

    return () => {
      cancelled = true;
      clearTimeout(timer);
    };
  }, [open, value, disabled, fetchSuggestions]);

  const handleChoose = (item) => {
    const chosenName = typeof item === 'string' ? item : item?.name || '';
    onSelect?.(chosenName, item);
    setOpen(false);
  };

  const handleKeyDown = (e) => {
    if (!open && (e.key === 'ArrowDown' || e.key === 'Enter')) {
      setOpen(true);
      return;
    }
    if (!open) return;

    if (e.key === 'ArrowDown') {
      e.preventDefault();
      setActiveIndex((prev) => Math.min(visibleSuggestions.length - 1, prev + 1));
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      setActiveIndex((prev) => Math.max(0, prev - 1));
    } else if (e.key === 'Enter' && activeIndex >= 0 && visibleSuggestions[activeIndex]) {
      e.preventDefault();
      handleChoose(visibleSuggestions[activeIndex]);
    } else if (e.key === 'Escape') {
      setOpen(false);
    }
  };

  return (
    <div className={`salo-ph-field ${className}`.trim()} ref={wrapRef}>
      <label className="salo-ph-label" htmlFor={inputId}>
        {label}
        {required && <span className="salo-ph-required">*</span>}
      </label>
      <div className="salo-ph-input-wrap" ref={inputWrapRef}>
        <input
          id={inputId}
          name={`salo_loc_${inputId}`}
          type="text"
          role="combobox"
          aria-expanded={open}
          aria-controls={listId}
          aria-autocomplete="list"
          className={`salo-ph-input ${error ? 'is-error' : ''}`}
          value={value}
          placeholder={placeholder}
          disabled={disabled}
          autoComplete="off"
          onFocus={(e) => {
            setOpen(true);
            scrollFieldIntoView(e.currentTarget);
          }}
          onChange={(e) => {
            onChangeText?.(e.target.value);
            setOpen(true);
          }}
          onKeyDown={handleKeyDown}
        />
        {value && !disabled && (
          <button
            type="button"
            className="salo-ph-clear-btn"
            aria-label={`Clear ${label}`}
            onClick={() => {
              onChangeText?.('');
              onSelect?.('', null);
              setOpen(true);
            }}
          >
            ✕
          </button>
        )}

        {open && !disabled && dropdownStyle && typeof document !== 'undefined' && createPortal(
          <ul
            ref={listRef}
            id={listId}
            role="listbox"
            className="salo-ph-suggestions salo-ph-suggestions--portal"
            style={dropdownStyle}
          >
            {visibleSuggestions.length > 0 ? (
              visibleSuggestions.map((item, idx) => {
                const name = typeof item === 'string' ? item : item.name;
                const subtitle = typeof item === 'object' && item !== null ? item.subtitle : '';
                return (
                  <li key={`${name}-${subtitle || idx}`} role="option" aria-selected={idx === activeIndex}>
                    <button
                      type="button"
                      className={`salo-ph-suggestion-item ${idx === activeIndex ? 'is-active' : ''}`}
                      onMouseDown={(e) => {
                        e.preventDefault();
                        handleChoose(item);
                      }}
                    >
                      <span>{name}</span>
                      {subtitle ? <span className="salo-ph-suggestion-sub">{subtitle}</span> : null}
                    </button>
                  </li>
                );
              })
            ) : loading ? (
              <li className="salo-ph-suggestion-empty">Searching…</li>
            ) : (
              <li className="salo-ph-suggestion-empty">{emptyMessage}</li>
            )}
          </ul>,
          document.body,
        )}
      </div>

      {error ? (
        <span className="salo-ph-error">{error}</span>
      ) : hint ? (
        <span className="salo-ph-hint">{hint}</span>
      ) : null}
    </div>
  );
}
