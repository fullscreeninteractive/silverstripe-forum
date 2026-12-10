<tr<% if $HasUnread %> class="forum__row--unread"<% end_if %>>
    <td>
        <a class="forum__topic-title" href="$Link">$Title</a>
        <% if $HasUnread %><span class="forum__unread-badge"><%t Forum.UNREAD "New" %></span><% end_if %>
        <% if $Content || $Moderators %>
            <div class="forum__summary">
                <p>$Content.LimitCharacters(80)</p>

                <% if $Moderators %>
                <p>Moderators: <% loop $Moderators %>
                <a href="$Link">$Nickname</a>
                <% if not $Last %>, <% end_if %><% end_loop %></p>
            <% end_if %>
            </div>
        <% end_if %>
    </td>

    <td class="forum__count">
        $NumTopics
    </td>

    <td class="forum__count">
        $NumPosts
    </td>

    <td class="forum__last-post">
        <% if $LatestPost %>
            <% with $LatestPost %>
                <a href="{$Link}" class="forum__topic-title">{$Title}</a>
                <p class="forum__post-date">{$Created.Ago}</p>

                <% with $Author %>
                    <p>by <% if $Link %><a href="$Link">{$Nickname}</a><% else %><span>{$Nickname}</span><% end_if %></p>
                <% end_with %>
            <% end_with %>
        <% end_if %>
    </td>
</tr>
