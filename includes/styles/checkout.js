/* =================================
   SENDU CHECKOUT INTERACTIVITY
   ================================= */

jQuery(document).ready(function($) {

  // Bail out si no vienen datos del loader (defensa)
  if (!window.sendu_checkout_data) return;

  // Campos que NO deben gatillar recálculo de tarifas (solo UX visual)
  var senduIgnoreUpdateSelectors = [
    'input#billing_city',       'input[name="billing_city"]',
    'input#billing_postcode',   'input[name="billing_postcode"]',
    'input#billing_address_1',  'input[name="billing_address_1"]',
    'input#billing_address_2',  'input[name="billing_address_2"]',
    'select#billing_country',   'select[name="billing_country"]',
    'input#shipping_city',      'input[name="shipping_city"]',
    'input#shipping_postcode',  'input[name="shipping_postcode"]',
    'input#shipping_address_1', 'input[name="shipping_address_1"]',
    'input#shipping_address_2', 'input[name="shipping_address_2"]',
    'select#shipping_country',  'select[name="shipping_country"]'
  ].join(', ');

  // Parchear wc_checkout_form.input_changed para ignorar cambios en los
  // campos no relevantes. siempre permitimos que el campo de comuna siga
  // funcionando normalmente, ya que queremos que dispare el recálculo.
  (function patchInputChangedOnce() {
    var patched = false;

    function tryPatch() {
      if (patched) return;

      if (typeof wc_checkout_form !== 'undefined' &&
          wc_checkout_form &&
          typeof wc_checkout_form.input_changed === 'function') {

        var sendu_original_input_changed = wc_checkout_form.input_changed;

        wc_checkout_form.input_changed = function(e) {
          var $target = e && e.target ? $(e.target) : $();

          if ($target.length && $target.is(senduIgnoreUpdateSelectors)) {
            // no dispara update_checkout
            return;
          }

          return sendu_original_input_changed.call(this, e);
        };

        patched = true;
      }
    }

    tryPatch();
    $(document.body).on('init_checkout updated_checkout', tryPatch);
  })();

  // Asegurar update_checkout al cambiar comuna (state) sin duplicar llamadas
  function senduEnsureUpdateOnStateChange(selector) {
    $(document.body).on('change', selector, function() {
      var didNativeUpdate = false;

      function onUpdate() {
        didNativeUpdate = true;
        $(document.body).off('update_checkout.senduProbe', onUpdate);
      }

      $(document.body).on('update_checkout.senduProbe', onUpdate);

      setTimeout(function() {
        $(document.body).off('update_checkout.senduProbe', onUpdate);
        if (!didNativeUpdate) {
          $(document.body).trigger('update_checkout');
        }
      }, 200);
    });
  }

  senduEnsureUpdateOnStateChange('select#billing_state');
  senduEnsureUpdateOnStateChange('select#shipping_state');

  // Mapeo de courier_id a logo: archivo + alto en px.
  // Los archivos están recortados al contenido (sin márgenes transparentes) para que el borde
  // izquierdo del logo coincida con el texto de la fecha. El alto se ajusta a la proporción de
  // cada logo (~ sqrt(1000 / (ancho/alto)), entre 14 y 22 px) para que todos pesen parecido.
  var courierLogos = {
    '1': { file: 'bluexpress.svg',   h: 21 },
    '2': { file: 'chilexpress.svg',  h: 14 },
    '3': { file: 'correos.svg',      h: 14 },
    '4': { file: 'starken.png',      h: 17 },
    '6': { file: 'ots.png',          h: 17 },
    '7': { file: 'homedelivery.png', h: 22 },
    '8': { file: '99minutos.png',    h: 16 }
  };

  // URL base para los logos
  var logoBaseUrl = sendu_checkout_data.plugin_url + 'includes/logos/';

  function forceContainerStyles() {
    $('.woocommerce-shipping-methods li').addClass('sendu-li-ready');
  }

  // Reemplaza label por (logo|etiqueta) + fecha (y mantiene el precio)
  function replaceCourierLabelsWithLogos() {
  var courierNames = {
    '1': 'Bluexpress',
    '2': 'Chilexpress',
    '3': 'Correos',
    '4': 'Starken',
    '6': 'Ots',
    '7': 'HomeDelivery',
    '8': '99 Minutos'
  };
  var mesesAbrev = {
    'enero': 'ene', 'febrero': 'feb', 'marzo': 'mar', 'abril': 'abr',
    'mayo': 'may', 'junio': 'jun', 'julio': 'jul', 'agosto': 'ago',
    'septiembre': 'sep', 'octubre': 'oct', 'noviembre': 'nov', 'diciembre': 'dic'
  };

  var SHOW_TRANSPORT = !!sendu_checkout_data.show_transport;
  var CUSTOM_LABEL = (sendu_checkout_data.custom_label || 'domicilio').trim();

  $('.woocommerce-shipping-methods li').each(function () {
    var $li = $(this);
    var $radio = $li.find('input[name^="shipping_method"]');
    var methodVal = ($radio.val() || '').toString();

    // Sólo métodos Sendu
    if (!/^sendu(?::|$)/i.test(methodVal)) return;

    // Usamos <label> si existe, si no el <li> directo
    var $label = $li.find('label').first();
    var $target = $label.length ? $label : $li;

    // Evitar reprocesar
    if ($target.data('sendu-processed')) return;

    // Extraer texto original (fecha + courier)
    var originalText = $target.text().trim();

    // Detectar textos de envío gratis (Gratis, Free, Envío gratis, etc.)
    var freeLabel = '';
    var freeMatch = originalText.match(/\b(env[ií]o gratis|envio gratis|gratis|free)\b/i);
    if (freeMatch) {
      freeLabel = freeMatch[0];
    }

    // Capturar precio
    var priceHtml = '';
    var $priceInLabel = $target.find('.woocommerce-Price-amount').last();
    if ($priceInLabel.length) {
      priceHtml = $priceInLabel[0].outerHTML;
    } else {
      var $priceInLi = $li.find('.woocommerce-Price-amount').last();
      if ($priceInLi.length) {
        priceHtml = $priceInLi[0].outerHTML;
        $priceInLi.remove(); // evitar duplicado
      }
    }

    // Extraer y abreviar fecha
    var m = originalText.match(/([a-záéíóúñ]+ \d{1,2} de [a-záéíóúñ]+)/i);
    var dateStr = '';
    if (m) {
      var cleanDate = m[1].trim().replace(/\s*\([^)]*servicio[^)]*\)/gi, '');
      Object.keys(mesesAbrev).forEach(function (mes) {
        cleanDate = cleanDate.replace(new RegExp('\\bde\\s+' + mes + '\\b', 'i'), ' ' + mesesAbrev[mes]);
      });
      dateStr = 'Llega ' + cleanDate;
    }

    // Columna derecha: el precio, o la etiqueta "Gratis" cuando el envío no tiene costo
    var priceCol = '';
    if (priceHtml) {
      priceCol = '<div class="sendu-shipping-price">' + priceHtml + '</div>';
    } else if (freeLabel) {
      priceCol = '<div class="sendu-shipping-price"><span class="sendu-free-badge">Gratis</span></div>';
    }

    // Logo del courier (o etiqueta personalizada): va en la primera fila, junto al precio
    var logoHtml = '';
    if (SHOW_TRANSPORT) {
      var logo = null, nameForAlt = '';
      $.each(courierLogos, function (id, cfg) {
        var name = courierNames[id];
        if (new RegExp('\\b' + name + '\\b', 'i').test(originalText)) {
          logo = cfg;
          nameForAlt = name;
          return false;
        }
      });
      if (logo) {
        logoHtml += '<div class="sendu-logo-slot">' +
                      '<img src="' + logoBaseUrl + logo.file + '" alt="' + nameForAlt + '" ' +
                      'class="sendu-courier-logo" style="height:' + logo.h + 'px">' +
                    '</div>';
      } else {
        // Courier sin logo: mostrar su nombre en texto (el label trae "<courier> <fecha> [Gratis]: <precio>")
        var $nameSrc = $target.clone();
        $nameSrc.find('.woocommerce-Price-amount').remove();
        var courierText = $nameSrc.text();
        if (m) courierText = courierText.replace(m[1], '');
        courierText = courierText.replace(/\b(env[ií]o gratis|gratis|free)\b/ig, '').replace(/[\s:–-]+$/g, '').trim();
        if (courierText) {
          logoHtml += '<div class="sendu-custom-label">' + $('<div>').text(courierText).html() + '</div>';
        }
      }
    } else {
      var safeLabel = $('<div>').text(CUSTOM_LABEL).html();
      logoHtml += '<div class="sendu-custom-label">' + safeLabel + '</div>';
    }

    // Fila 1: logo + precio. Fila 2 (debajo, ancho completo): fecha estimada.
    // La fecha va en su propia fila para que quepan textos largos (fechas de
    // fin de año, couriers con nombre largo sin logo) sin partirse en 3
    // líneas apretadas contra el logo.
    var row1 = '<div class="sendu-row1">' + logoHtml + priceCol + '</div>';
    var dateHtml = dateStr ? '<div class="sendu-delivery-date">' + dateStr + '</div>' : '';

    var html = '<div class="sendu-shipping-option">' + row1 + dateHtml + '</div>';

    // Reemplazar contenido visual
    $target.empty().html(html).data('sendu-processed', true);
    // Si Woo pintó el input como hidden (caso de solo 1 método), marcamos manualmente como seleccionado
    if ($radio.attr('type') === 'hidden') {
      $li.addClass('selected');
    }

    // Accesibilidad mínima (sólo si hay label e id)
    if ($label.length && $radio.attr('id')) {
      $label.attr('for', $radio.attr('id'));
    }
  });
}

  // Selección visual
  function handleShippingSelection() {
    $('.woocommerce-shipping-methods li').removeClass('selected');
    $('.woocommerce-shipping-methods input[type="radio"]:checked').closest('li').addClass('selected');
  }

  // Run
  handleShippingSelection();
  replaceCourierLabelsWithLogos();

  // Cambios
  $(document).on('change', '.woocommerce-shipping-methods input[type="radio"]', function() {
    handleShippingSelection();
  });

  // Click en label
  $(document).on('click', '.woocommerce-shipping-methods label', function() {
    var $radio = $(this).siblings('input[type="radio"]');
    if ($radio.length) {
      $radio.prop('checked', true).trigger('change');
      handleShippingSelection();
    }
  });



  // Teclado
  $(document).on('keydown', '.woocommerce-shipping-methods input[type="radio"]', function(e) {
    if (e.key === 'Enter' || e.key === ' ') {
      $(this).prop('checked', true).trigger('change');
      handleShippingSelection();
    }
  });



  // After AJAX
  $(document).on('updated_checkout', function() {
    handleShippingSelection();
    forceContainerStyles();
    setTimeout(replaceCourierLabelsWithLogos, 100);
  });

  // Load/Resize
  $(window).on('load resize', forceContainerStyles);

});
