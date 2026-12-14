/**
 * main.js — shared front-end utilities for the Student Identity & Portfolio System.
 *
 * This file has no dependencies beyond Bootstrap's bundle (already loaded on every
 * page) and is safe to include everywhere via:
 *   <script src="../assets/js/main.js"></script>
 * (adjust the relative path depending on how deep the current page is nested).
 *
 * Everything here is opt-in via data-attributes, so pages that don't use a
 * feature simply don't pay for it - nothing runs automatically except the
 * DOMContentLoaded bootstrapping at the bottom.
 */

/* ------------------------------------------------------------------ */
/* 1. Auto-dismiss success/info alerts after a few seconds             */
/*    Usage: add class "alert-auto-dismiss" to any Bootstrap alert.    */
/* ------------------------------------------------------------------ */
function initAutoDismissAlerts(delayMs = 4000) {
  document.querySelectorAll('.alert-auto-dismiss, .alert-success').forEach((alertEl) => {
    setTimeout(() => {
      alertEl.classList.add('fade-out');
      setTimeout(() => alertEl.remove(), 400);
    }, delayMs);
  });
}

/* ------------------------------------------------------------------ */
/* 2. Live character counters for text areas with a maxlength.         */
/*    Usage: <textarea maxlength="500" data-char-counter></textarea>   */
/*           <span data-char-counter-for="thatTextareaId"></span>      */
/*    or simply add data-char-counter and a <small> sibling will be    */
/*    created automatically showing "N / max characters".              */
/* ------------------------------------------------------------------ */
function initCharCounters() {
  document.querySelectorAll('[data-char-counter]').forEach((field) => {
    const max = parseInt(field.getAttribute('maxlength'), 10);
    if (!max) return;

    let counter = field.nextElementSibling;
    const alreadyHasCounter = counter && counter.classList.contains('char-counter-label');
    if (!alreadyHasCounter) {
      counter = document.createElement('small');
      counter.className = 'char-counter-label text-muted d-block mt-1';
      field.insertAdjacentElement('afterend', counter);
    }

    const update = () => {
      const remaining = max - field.value.length;
      counter.textContent = `${field.value.length} / ${max} characters`;
      counter.classList.toggle('text-danger', remaining < 0);
    };
    field.addEventListener('input', update);
    update();
  });
}

/* ------------------------------------------------------------------ */
/* 3. Generic "are you sure?" confirmation for any form, replacing     */
/*    scattered inline onsubmit="return confirm(...)" attributes.      */
/*    Usage: <form data-confirm="Delete this record?">                 */
/* ------------------------------------------------------------------ */
function initConfirmForms() {
  document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (e) => {
      const message = form.getAttribute('data-confirm') || 'Are you sure?';
      if (!window.confirm(message)) {
        e.preventDefault();
      }
    });
  });
}

/* ------------------------------------------------------------------ */
/* 4. Debounced "live" filtering for simple client-side search boxes.  */
/*    Usage: <input data-live-filter-for="#studentsTable tbody tr">    */
/*    Filters rows by their visible text content. For real database    */
/*    search (e.g. admin/students.php), the server-side GET form is    */
/*    used instead - this is only for quick client-side narrowing of   */
/*    a table already on the page.                                     */
/* ------------------------------------------------------------------ */
function initLiveFilters() {
  document.querySelectorAll('[data-live-filter-for]').forEach((input) => {
    const selector = input.getAttribute('data-live-filter-for');
    let debounceTimer;

    input.addEventListener('input', () => {
      clearTimeout(debounceTimer);
      debounceTimer = setTimeout(() => {
        const query = input.value.trim().toLowerCase();
        document.querySelectorAll(selector).forEach((row) => {
          const text = row.textContent.toLowerCase();
          row.style.display = text.includes(query) ? '' : 'none';
        });
      }, 150);
    });
  });
}

/* ------------------------------------------------------------------ */
/* 5. File input preview - shows the selected filename (and a thumb-   */
/*    nail for images) next to a file input, so students get instant   */
/*    feedback before submitting an upload form.                       */
/*    Usage: <input type="file" data-file-preview>                     */
/* ------------------------------------------------------------------ */
function initFilePreviews() {
  document.querySelectorAll('input[type="file"][data-file-preview]').forEach((input) => {
    let preview = input.nextElementSibling;
    const alreadyHasPreview = preview && preview.classList.contains('file-preview-label');
    if (!alreadyHasPreview) {
      preview = document.createElement('div');
      preview.className = 'file-preview-label small text-muted mt-1';
      input.insertAdjacentElement('afterend', preview);
    }

    input.addEventListener('change', () => {
      const file = input.files[0];
      if (!file) {
        preview.textContent = '';
        return;
      }
      const sizeKb = Math.round(file.size / 1024);
      preview.textContent = `Selected: ${file.name} (${sizeKb} KB)`;
    });
  });
}

/* ------------------------------------------------------------------ */
/* 6. Simple password-match validation for register/reset-password     */
/*    forms without needing a full JS validation library.              */
/*    Usage: two inputs with data-password-match="group-name",         */
/*    and a <div data-password-match-error="group-name"> to show text. */
/* ------------------------------------------------------------------ */
function initPasswordMatchValidation() {
  const groups = {};
  document.querySelectorAll('[data-password-match]').forEach((input) => {
    const group = input.getAttribute('data-password-match');
    groups[group] = groups[group] || [];
    groups[group].push(input);
  });

  Object.entries(groups).forEach(([group, inputs]) => {
    if (inputs.length < 2) return;
    const errorEl = document.querySelector(`[data-password-match-error="${group}"]`);

    const check = () => {
      const match = inputs[0].value === inputs[1].value;
      const bothFilled = inputs[0].value.length > 0 && inputs[1].value.length > 0;
      if (errorEl) {
        errorEl.classList.toggle('d-none', !bothFilled || match);
      }
      inputs.forEach((i) => i.classList.toggle('is-invalid', bothFilled && !match));
    };
    inputs.forEach((i) => i.addEventListener('input', check));
  });
}

/* ------------------------------------------------------------------ */
/* 7. Live inline field validation - real-time feedback matching the   */
/*    same rules the PHP backend enforces (name format, password       */
/*    strength, basic email format). This is a UX convenience layer     */
/*    only: the PHP backend in includes/security.php is still the       */
/*    real, authoritative validator and re-checks everything on submit. */
/*    Usage: add data-validate="name" | "email" | "password" to an      */
/*    <input>. A red message appears/disappears as the user types, and   */
/*    the form is blocked from submitting while any such field is        */
/*    invalid (again, on top of - not instead of - server validation).   */
/* ------------------------------------------------------------------ */
const FIELD_VALIDATORS = {
  name(value) {
    const v = value.trim();
    if (v === '') return null; // don't nag before the user has typed anything
    if (v.length < 2) return 'Name must be at least 2 characters long.';
    if (v.length > 100) return 'Name must not exceed 100 characters.';
    if (!/[A-Za-zÀ-ÖØ-öø-ÿ]/.test(v)) return 'Name cannot consist only of numbers or symbols.';
    if (!/^[A-Za-zÀ-ÖØ-öø-ÿ' .-]+$/.test(v)) return 'Name can only contain letters, spaces, hyphens, and apostrophes.';
    return null;
  },
  email(value) {
    const v = value.trim();
    if (v === '') return null;
    // Simple, readable check - the real format check happens server-side too.
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) return 'Please enter a valid email address (e.g. name@example.com).';
    return null;
  },
  password(value) {
    if (value === '') return null;
    if (value.length < 8) return 'Password must contain at least 8 characters.';
    if (value.length > 72) return 'Password must not exceed 72 characters.';
    if (!/[A-Za-z]/.test(value)) return 'Password must contain at least one letter.';
    if (!/[0-9]/.test(value)) return 'Password must contain at least one number.';
    if (!/[^A-Za-z0-9]/.test(value)) return 'Password must contain at least one special character (e.g. ! @ # $ %).';
    return null;
  },
};

function initLiveFieldValidation() {
  const fields = document.querySelectorAll('[data-validate]');
  if (!fields.length) return;

  fields.forEach((field) => {
    const type = field.getAttribute('data-validate');
    const validator = FIELD_VALIDATORS[type];
    if (!validator) return;

    let msgEl = field.nextElementSibling;
    if (!msgEl || !msgEl.classList.contains('live-validate-msg')) {
      msgEl = document.createElement('div');
      msgEl.className = 'live-validate-msg text-danger small mt-1 d-none';
      field.insertAdjacentElement('afterend', msgEl);
    }

    const runCheck = () => {
      const error = validator(field.value);
      if (error) {
        msgEl.textContent = error;
        msgEl.classList.remove('d-none');
        field.classList.add('is-invalid');
      } else {
        msgEl.classList.add('d-none');
        field.classList.remove('is-invalid');
      }
      return !error;
    };

    field.addEventListener('input', runCheck);
    field.addEventListener('blur', runCheck);
    field._runLiveValidation = runCheck;
  });

  // Block submission if any data-validate field is currently invalid or
  // required-but-empty, and jump the user to the first problem field.
  const forms = new Set();
  fields.forEach((f) => { if (f.form) forms.add(f.form); });

  forms.forEach((form) => {
    form.addEventListener('submit', (e) => {
      let firstInvalid = null;
      form.querySelectorAll('[data-validate]').forEach((field) => {
        if (field.hasAttribute('required') && field.value.trim() === '') {
          field.classList.add('is-invalid');
          const msgEl = field.nextElementSibling;
          if (msgEl && msgEl.classList.contains('live-validate-msg')) {
            msgEl.textContent = 'This field is required.';
            msgEl.classList.remove('d-none');
          }
          firstInvalid = firstInvalid || field;
        } else if (field._runLiveValidation && !field._runLiveValidation()) {
          firstInvalid = firstInvalid || field;
        }
      });
      if (firstInvalid) {
        e.preventDefault();
        firstInvalid.focus();
      }
    });
  });
}

/* ------------------------------------------------------------------ */
/* Bootstrap everything that's present on the current page.            */
/* ------------------------------------------------------------------ */
document.addEventListener('DOMContentLoaded', () => {
  initAutoDismissAlerts();
  initCharCounters();
  initConfirmForms();
  initLiveFilters();
  initFilePreviews();
  initPasswordMatchValidation();
  initLiveFieldValidation();
});
