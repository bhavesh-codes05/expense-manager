<?php include("../includes/header.php"); ?>

<div class="container d-flex justify-content-center">
  <div class="col-md-4 p-4 bg-white rounded shadow-sm">
    <h3 class="text-center mb-3">Create Account</h3>

    <?php if(isset($_SESSION['error'])): ?>
        <div class="alert alert-danger"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
    <?php endif; ?>

    <form action="register_process.php" method="post">
        <input class="form-control mb-2" type="text" name="name" placeholder="Full Name" required>
        <input class="form-control mb-2" type="email" name="email" placeholder="Email" required>
        <input class="form-control mb-3" type="password" name="password" placeholder="Password" required>
        <button class="btn btn-dark w-100" type="submit">Register</button>
    </form>

    <div class="mt-3 text-center">
        <small>Already registered? <a href="login.php">Login</a></small>
    </div>
  </div>
</div>

<?php include("../includes/footer.php"); ?>
