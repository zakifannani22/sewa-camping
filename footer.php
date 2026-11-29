</main>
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
</script>
</body>
</html>
