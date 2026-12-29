// The page with the form for readers and their answers: see resources/views/leads.blade.php.
const { confirmForms } = await import(`./forms.js${new URL(import.meta.url).search}`);
confirmForms();

// Only what belongs to the chosen place.
const pages = document.getElementById('free_pages');
const follow = () => { pages.closest('.field').hidden = document.querySelector('[name="place"]:checked')?.value !== 'page'; };
for (const place of document.querySelectorAll('[name="place"]')) place.addEventListener('change', follow);
follow();
document.querySelector('[aria-invalid="true"]')?.focus();
