<?php $this->load->view("partial/header"); ?>

<div class="jumbotron text-center" style="margin-top:20px;">
	<h1>Hello, <?php echo htmlspecialchars($user_info->first_name, ENT_QUOTES, 'UTF-8'); ?>!</h1>
	<p>Welcome back to <?php echo htmlspecialchars($this->config->item('company'), ENT_QUOTES, 'UTF-8'); ?>. We're glad to have you here.</p>
</div>

<?php $this->load->view("partial/footer"); ?>
