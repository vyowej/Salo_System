import UiIcon from '../../../components/common/AppIcons';
import { useRef, useState, useEffect, useCallback, forwardRef } from 'react';

const CATEGORY_ICON_MAP = [
  { match: /^all$/i, icon: 'utensils' },
  { match: /filipino|lutong|pinoy|kapampangan|ilocano|bicol/i, icon: 'soup' },
  { match: /grill|bbq|inasal|barbecue|ihaw|roast/i, icon: 'flame' },
  { match: /seafood|fish|crab|shrimp/i, icon: 'fish' },
  { match: /noodle|ramen|pancit|lomi|mami|pasta/i, icon: 'soup' },
  { match: /cafe|coffee|bakery|bread|pastry|merienda/i, icon: 'croissant' },
  { match: /dessert|sweet|halo|ice cream|cake/i, icon: 'ice-cream' },
  { match: /pizza|italian/i, icon: 'pizza' },
  { match: /japanese|sushi|korean|asian|chinese|thai/i, icon: 'utensils' },
  { match: /healthy|salad|vegan|vegetarian|organic/i, icon: 'salad' },
  { match: /burger|fast|sandwich|chicken|wings/i, icon: 'burger' },
  { match: /drink|tea|boba|juice|beverage/i, icon: 'cup' },
  { match: /breakfast|silog|brunch/i, icon: 'egg' },
];

function getCategoryIconName(label = '') {
  const normalized = String(label).trim();
  for (const entry of CATEGORY_ICON_MAP) {
    if (entry.match.test(normalized)) {
      return entry.icon;
    }
  }
  return 'utensils';
}

const CategoryChips = forwardRef(function CategoryChips(
  { categories = [], activeCategory = 'All', onSelectCategory },
  sectionRef
) {
  const trackRef = useRef(null);
  const chipRefs = useRef({});
  const [pillStyle, setPillStyle] = useState({ width: 0, left: 0, ready: false });

  const allLabels = ['All', ...categories.map((cat) => (typeof cat === 'string' ? cat : cat.name)).filter(Boolean)];

  const updateActivePill = useCallback(() => {
    const activeBtn = chipRefs.current[activeCategory];
    const track = trackRef.current;
    if (!activeBtn || !track) return;

    setPillStyle({
      left: activeBtn.offsetLeft,
      width: activeBtn.offsetWidth,
      ready: true,
    });
  }, [activeCategory]);

  useEffect(() => {
    updateActivePill();
    window.addEventListener('resize', updateActivePill);
    return () => window.removeEventListener('resize', updateActivePill);
  }, [updateActivePill, allLabels.length]);

  const handleSelect = (label) => {
    onSelectCategory(label);
    const btn = chipRefs.current[label];
    if (btn && typeof btn.scrollIntoView === 'function') {
      btn.scrollIntoView({ behavior: 'smooth', inline: 'nearest', block: 'nearest' });
    }
  };

  return (
    <section
      ref={sectionRef}
      className="customer-categories-section customer-stagger-item"
      style={{ '--stagger-index': 2 }}
      aria-label="Filter by food category"
    >
      <div className="customer-categories-bar" ref={trackRef}>
        <span
          className={`customer-categories-pill-slider${pillStyle.ready ? ' is-ready' : ''}`}
          style={{
            width: `${pillStyle.width}px`,
            transform: `translate3d(${pillStyle.left}px, 0, 0)`,
          }}
          aria-hidden="true"
        />
        {allLabels.map((label) => {
          const isActive = activeCategory === label;
          return (
            <button
              key={label}
              ref={(node) => {
                if (node) {
                  chipRefs.current[label] = node;
                }
              }}
              type="button"
              className={`category-chip${isActive ? ' active' : ''}${pillStyle.ready ? ' has-slider' : ''}`}
              onClick={() => handleSelect(label)}
              aria-pressed={isActive}
            >
              <span className="category-chip__icon" aria-hidden="true">
                <UiIcon name={getCategoryIconName(label)} size={15} />
              </span>
              <span className="category-chip__label">{label}</span>
            </button>
          );
        })}
      </div>
    </section>
  );
});

export default CategoryChips;
