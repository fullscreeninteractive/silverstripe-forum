<p><%t ForumMember_TopicNotification_ss.HI "Hi" %></p>

<p><%t ForumMember_TopicEditNotification_ss.EDITEDPOSTMESSAGE "A post has been edited in a topic you've subscribed to" %> - '$Thread.Title' <% if $Author %><%t ForumMember_TopicNotification_ss.BY "by" %> {$Author.Nickname}.<% end_if %></p>

<ul>
	<li><a href="$AbsoluteLink"><%t ForumMember_TopicEditNotification_ss.VIEWPOST "View the edited post" %></a></li>
	<li><a href="$UnsubscribeLink"><%t ForumMember_TopicNotification_ss.UNSUBSCRIBETEXT "Unsubscribe from the topic" %></a></li>
</ul>

<p>
	Thanks,<br />
	The Forum Team.
</p>

<p>NOTE: This is an automated email, any replies you make may not be read.</p>
