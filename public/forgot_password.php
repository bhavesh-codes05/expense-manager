<?php include("../includes/header.php"); ?>

<div class="container d-flex justify-content-center">
  <div class="col-md-4 p-4 bg-white rounded shadow-sm">
    <h3 class="text-center mb-3">Forgot Password</h3>

    <?php if(isset($_SESSION['error'])): ?>
        <div class="alert alert-danger"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
    <?php endif; ?>
    <?php if(isset($_SESSION['success'])): ?>
        <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
    <?php endif; ?>

    <form action="forgot_password_process.php" method="post">
        <input class="form-control mb-3" type="email" name="email" placeholder="Enter your registered email" required>
        <button class="btn btn-dark w-100" type="submit">Send Reset Link</button>
    </form>

    <div class="mt-3 text-center">
        <small><a href="login.php">Back to Login</a></small>
    </div>
  </div>
</div>

<?php include("../includes/footer.php"); ?>
