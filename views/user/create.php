<?php $form = \yii\widgets\ActiveForm::begin(); ?>

<?= $form->field($model, 'username')->textInput(); ?>
<?= $form->field($model, 'password')->passwordInput(['value' => '']); ?>
<?= $form->field($model, 'role')->dropDownList($roles); ?>
<?= $form->field($model, 'gorev')->dropDownList(['Elektrik' => 'Elektrik', 'Mekanik' => 'Mekanik', 'Diğer' => 'Diğer']); ?>
<button class="btn btn-success">Kaydet</button>

<?php \yii\widgets\ActiveForm::end(); ?>

