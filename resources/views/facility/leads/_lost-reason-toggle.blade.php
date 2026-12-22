{{-- The "lost reason" field shows only while the stage select next to it is on "lost" --}}
<script>
document.querySelectorAll('select[data-lost-toggle]').forEach(function (stage) {
    const target = document.querySelector(stage.dataset.lostToggle);
    const field = target.matches('select') ? target : target.querySelector('select');
    const sync = function () {
        const lost = stage.value === 'lost';
        target.style.display = lost ? '' : 'none';
        field.disabled = !lost;
    };
    stage.addEventListener('change', sync);
    sync();
});
</script>
