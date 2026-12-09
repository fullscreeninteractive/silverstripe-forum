<div id="CurrentAttachments">
    <h4><%t Forum.CURRENTATTACHMENTS "Current Attachments" %></h4>
    <ul>
        <% loop $Attachments %>
            <li class="attachment-$Attachment.ID">$Attachment.Name [<a href="$DeleteURL" rel="$Attachment.ID" class="deleteAttachment"><%t Forum.REMOVE "remove" %></a>]</li>
        <% end_loop %>
    </ul>
</div>
