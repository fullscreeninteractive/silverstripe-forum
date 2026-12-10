<div class="forum__post-preview">
    <h4 class="forum__post-preview-heading"><%t Forum.PREVIEWHEADING "Preview" %></h4>
    <% if $PreviewTitle %><h5 class="forum__post-title">$PreviewTitle</h5><% end_if %>
    <div class="forum__post-type">
        $PreviewContent
    </div>
    <p class="forum__post-preview-note"><%t Forum.PREVIEWNOTE "This post has not been saved yet. Attachments need to be selected again before posting." %></p>
</div>
