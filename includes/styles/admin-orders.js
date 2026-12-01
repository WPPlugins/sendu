jQuery(function($){
	function senduNotice(msg,type){
		type = type || 'success';
		var $n = $('<div class="notice notice-'+type+' is-dismissible" style="margin:10px 0;"><p><strong>'+msg+'</strong></p></div>');
		var $anchor = $('.wp-header-end');
		if($anchor.length){ $anchor.after($n); } else { $('#wpbody-content').prepend($n); }
		setTimeout(function(){ $n.fadeOut(); }, 3000);
	}

	$(document).on('click','.sendu-generate-order-btn', function(e){
		e.preventDefault();
		var $btn    = $(this);
		var orderId = $btn.data('order-id');
		var nonce   = $btn.data('nonce');
		if(!orderId || !nonce) return;
		var original = $btn.text();
		$btn.text(senduI18n.generating).addClass('sendu-button-loading').prop('disabled', true);
		var fd = new FormData();
		fd.append('action','sendu_generate_order_ajax');
		fd.append('order_id',orderId);
		fd.append('nonce',nonce);
		$.ajax({url:ajaxurl,method:'POST',data:fd,processData:false,contentType:false,dataType:'json',timeout:30000})
		  .done(function(r){
			  if(r && r.success){
				  // Refrescar fragmento columnas
				  $.post(ajaxurl,{action:'sendu_get_order_columns_fragment',order_id:orderId,nonce:nonce}, function(res){
					  if(res && res.success && res.data && res.data.html){
						  var $row = $btn.closest('tr');
						  if($row.length){
							  var temp = $('<div/>').html('<table><tr>'+res.data.html+'</tr></table>');
							  var $newOrder    = temp.find('td[data-sendu-col="order"]');
							  var $newComments = temp.find('td[data-sendu-col="comments"]');
							  var $oldOrder    = $row.find('td.sendu_order, td.sendu_order_id, td.column-sendu_order, td.column-sendu_order_id').first();
							  var $oldComments = $row.find('td.sendu_comments, td.column-sendu_comments').first();
							  if($oldOrder.length && $newOrder.length){ $oldOrder.replaceWith($newOrder); }
							  if($oldComments.length && $newComments.length){ $oldComments.replaceWith($newComments); }
						  }
					  }
				  }, 'json');
				  senduNotice(senduI18n.otCreated,'success');
				  // No restaurar el botón, el fragmento reemplaza el contenido
			  } else {
				  var msg = (r && r.data) ? r.data : senduI18n.genericError;
				  senduNotice(senduI18n.genericError+': '+msg,'error');
				  $btn.text(original).removeClass('sendu-button-loading').prop('disabled', false);
			  }
		  })
		  .fail(function(){
			  senduNotice(senduI18n.connectionError,'error');
			  $btn.text(original).removeClass('sendu-button-loading').prop('disabled', false);
		  });
	});
});
