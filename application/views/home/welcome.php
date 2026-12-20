<?php $this->load->view("partial/header"); ?>

<div class="jumbotron text-center" style="margin-top:20px;">
	<h1>Welcome, <?php echo htmlspecialchars($user_info->first_name . ' ' . $user_info->last_name, ENT_QUOTES, 'UTF-8'); ?>!</h1>
	<p>This is a test page.</p>
</div>

<?php $this->load->view("partial/footer"); ?>
