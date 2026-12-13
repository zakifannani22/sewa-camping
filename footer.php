</div>
  </main>
</div>

<script>
document.querySelectorAll('[data-filter]').forEach((input) => {
  input.addEventListener('input', () => {
    const query = input.value.toLowerCase();
    const rows = document.querySelectorAll(`${input.dataset.filter} tbody tr`);

    rows.forEach((row) => {
      row.hidden = !row.textContent.toLowerCase().includes(query);
    });
  });
});

const sidebar = document.getElementById('app-sidebar');
const backdrop = document.getElementById('sidebar-backdrop');
const openBtn = document.getElementById('mobile-menu-open');
const closeBtn = document.getElementById('mobile-menu-close');

function setSidebar(open) {
  if (!sidebar || !backdrop) return;
  sidebar.classList.toggle('-translate-x-full', !open);
  backdrop.classList.toggle('hidden', !open);
}

openBtn?.addEventListener('click', () => setSidebar(true));
closeBtn?.addEventListener('click', () => setSidebar(false));
backdrop?.addEventListener('click', () => setSidebar(false));
</script>
</body>
</html>