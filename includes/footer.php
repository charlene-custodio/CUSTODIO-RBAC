<?php if (isLoggedIn()): ?>
        </div>

        <footer class="footer">
            <p>&copy; 2026 Student Attendance System. All rights reserved.</p>
        </footer>
    </div>
<?php endif; ?>

<script src="<?php echo getBaseUrl(); ?>assets/js/main.js"></script>
<script>
function toggleSidebar() {
    var sidebar = document.getElementById('appSidebar');
    if (sidebar) {
        sidebar.classList.toggle('active');
    }
}

window.addEventListener('resize', function () {
    if (window.innerWidth > 768) {
        var sidebar = document.getElementById('appSidebar');
        if (sidebar) {
            sidebar.classList.remove('active');
        }
    }
});

document.addEventListener('click', function (event) {
    var sidebar = document.getElementById('appSidebar');
    if (!sidebar || window.innerWidth > 768) return;

    var toggle = document.querySelector('.sidebar-toggle');
    var clickedInsideSidebar = sidebar.contains(event.target);
    var clickedToggle = toggle && toggle.contains(event.target);

    if (!clickedInsideSidebar && !clickedToggle) {
        sidebar.classList.remove('active');
    }
});
</script>
