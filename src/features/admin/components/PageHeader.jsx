import './AdminComponents.css';

export default function PageHeader({ eyebrow, title, description, subtitle, actions }) {
  const copy = description ?? subtitle;
  if (!eyebrow && !title && !copy && !actions) return null;

  const actionsOnly = !eyebrow && !title && !copy;

  return (
    <div className={`admin-page-header${actionsOnly ? ' admin-page-header--actions-only' : ''}`}>
      {!actionsOnly && (
        <div className="admin-page-header__copy">
          {eyebrow && <span className="admin-page-header__eyebrow">{eyebrow}</span>}
          {title && <h2 className="admin-page-header__title">{title}</h2>}
          {copy && <p className="admin-page-header__description">{copy}</p>}
        </div>
      )}
      {actions && <div className="admin-page-header__actions">{actions}</div>}
    </div>
  );
}
