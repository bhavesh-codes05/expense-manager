<?php
require("../config/db.php");
include("../includes/header.php");

$token = $_GET['token'] ?? '';

?>

<div class="container d-flex justify-content-center">
  <div class="col-md-4 p-4 bg-white rounded shadow-sm">
    <h3 class="text-center mb-3">Reset Password</h3>

    <form action="reset_password_process.php" method="post">
        <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
        <input class="form-control mb-3" type="password" name="password" placeholder="New Password" required>
        <button class="btn btn-dark w-100" type="submit">Update Password</button>
    </form>
  </div>
</div>

<?php include("../includes/footer.php"); ?>
