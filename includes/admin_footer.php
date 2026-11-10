<?php
/**
 * Tata letak admin (bagian bawah): tagline Bian's Cake dan penutup halaman.
 * Pasangannya: includes/admin_header.php (memakai variabel $icon dan $assetHref dari sana).
 */
?>
            </div><!-- /.admin-content -->

            <div class="admin-tagline">
                <?= $icon('admin-logo.svg', 'ai--tagline') ?>
                <div class="admin-tagline__text">
                    <p class="admin-tagline__script">Baked with Poetic Simplicity</p>
                    <p class="admin-tagline__desc">Sentuhan klasik kue basah dan cantiknya kue ulang tahun, <br>dibuat khusus untukmu</p>
                </div>
            </div>
        </main>

    </div><!-- /.admin-shell -->
</div><!-- /.page -->

<script src="<?= $assetHref('js', 'admin-products.js') ?>"></script>
</body>
</html>