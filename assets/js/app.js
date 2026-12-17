/**
 * ConnectSphere — progressive enhancement only.
 * Every feature below is optional; the app works with JavaScript disabled.
 *  1. Dismiss flash messages
 *  2. Confirm destructive forms (data-confirm)
 *  3. Show chosen filename + local image preview before upload
 *  4. Fill demo credentials on the login page
 */
(function () {
  'use strict';

  // 1. Dismiss flash messages
  document.addEventListener('click', function (event) {
    var closeButton = event.target.closest('[data-dismiss-flash]');
    if (!closeButton) {
      return;
    }
    var flash = closeButton.closest('.flash');
    if (!flash) {
      return;
    }
    flash.remove();
    var stack = document.querySelector('.flash-stack');
    if (stack && !stack.querySelector('.flash')) {
      stack.remove();
    }
  });

  // 2. Confirm destructive forms
  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!(form instanceof HTMLFormElement)) {
      return;
    }
    var message = form.getAttribute('data-confirm');
    if (message && !window.confirm(message)) {
      event.preventDefault();
    }
  });

  // 3. File name + image preview for upload inputs
  function clearPreview(container) {
    if (!container) {
      return;
    }
    container.hidden = true;
    container.innerHTML = '';
  }

  function handleFileChange(input) {
    var labelId = input.getAttribute('data-file-label');
    var label = labelId ? document.getElementById(labelId) : null;
    var previewId = input.getAttribute('data-preview');
    var previewContainer = previewId ? document.getElementById(previewId) : null;
    var file = input.files && input.files[0] ? input.files[0] : null;

    if (label) {
      var defaultText = label.getAttribute('data-default-text');
      if (defaultText === null) {
        defaultText = label.textContent;
        label.setAttribute('data-default-text', defaultText);
      }
      label.textContent = file ? file.name : defaultText;
    }

    if (!previewContainer) {
      return;
    }

    clearPreview(previewContainer);

    if (!file || !/^image\//.test(file.type)) {
      return;
    }

    // Inline profile preview uses an <img>; the composer uses a block preview.
    if (previewContainer.classList.contains('photo-preview-inline')) {
      var img = document.createElement('img');
      img.alt = 'Selected profile photo preview';
      img.src = URL.createObjectURL(file);
      img.onload = function () {
        URL.revokeObjectURL(img.src);
      };
      previewContainer.appendChild(img);
      previewContainer.hidden = false;
      return;
    }

    var previewImage = document.createElement('img');
    previewImage.alt = 'Selected image preview';
    previewImage.src = URL.createObjectURL(file);
    previewImage.onload = function () {
      URL.revokeObjectURL(previewImage.src);
    };
    previewContainer.appendChild(previewImage);
    previewContainer.hidden = false;
  }

  var fileInputs = document.querySelectorAll('input[type="file"][data-file-label]');
  Array.prototype.forEach.call(fileInputs, function (input) {
    input.addEventListener('change', function () {
      handleFileChange(input);
    });
  });

  // 4. Demo account quick-fill on login page
  var demoButtons = document.querySelectorAll('[data-demo-user]');
  Array.prototype.forEach.call(demoButtons, function (button) {
    button.addEventListener('click', function () {
      var identifier = document.getElementById('identifier');
      var password = document.getElementById('password');
      if (identifier) {
        identifier.value = button.getAttribute('data-demo-user') || '';
        identifier.focus();
      }
      if (password) {
        password.value = 'Password123!';
      }
    });
  });
})();
