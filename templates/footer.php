<?php if (!empty($authLayout)): ?>
      </div><!-- /.auth-content-inner -->
    </main>
  </div><!-- /.auth-shell -->
<?php else: ?>
  </main>

  <footer class="site-footer">
    <div class="site-footer-inner">
      <span class="brand brand-footer"><span class="brand-mark brand-mark-sm"><?= icon('globe', 17) ?></span> ConnectSphere</span>
      <span>Introduction to Database Systems bonus project · PHP 8 + MySQL/MariaDB</span>
    </div>
  </footer>
<?php endif; ?>
<script src="assets/js/app.js" defer></script>
</body>
</html>
