Configuration
================================

A number of options are configurable in the forum module. Most are in the CMS and can be customized on a per forum holder basis
which are configurable from the forum holder page.

An example of options which are configurable in the CMS include 

* Show In Categories - Group multiple forums into a 'category'. Eg Modules might be a category and Ecommerce, Forum would be forums in that category
* Display Signatures - Allow people to attach signatures to their posts
* Forbidden Words - List of words which will be removed from posts
* Viewers - set who can view this forum 
* Posters - set who can post to this forum
	
## YAML configuration

### Forum member group

New registrations (and members who update their forum profile) are added to a
group, which is also used for the "currently online" and "latest members" lists.
By default this is a group with the code `forum-members`, created if it doesn't
exist. To use a different group:

```yaml
FullscreenInteractive\SilverStripe\Forum\PageTypes\ForumHolder:
  member_group_code: 'community'
  member_group_title: 'Community'
```

Use `ForumHolder::getMemberGroup()` in your own code to look up the group.

## Customising post action links

`Includes/SinglePost.ss` builds the post action links (edit, delete, mark as
spam, ban, ghost) itself from URL methods on `Post`, so you can change the
markup by overriding the template in your theme:

* `$EditURL`, `$DeleteURL`: null when the current member lacks permission
* `$MarkAsSpamURL`, `$BanURL`, `$GhostURL`: null unless the member can moderate
* `$ReplyURL`, `$ShowURL`

The older `$EditLink`, `$DeleteLink` etc. methods still work and render
`Includes/ForumPostLink.ss`. The list of current attachments on the post form
renders `Includes/ForumCurrentAttachments.ss`.

### Rate limiting new members

To slow down spam from freshly registered accounts, members whose account is
younger than `topic_rate_limit_days` (default 7) can only start
(account age in days + 1) new topics per hour: 1 on their first day, 2 on
their second, and so on. Replies aren't limited, and admins and forum
moderators are never limited. Set it to 0 to turn this off:

```yaml
FullscreenInteractive\SilverStripe\Forum\PageTypes\Forum:
  topic_rate_limit_days: 0
```

### Notifications for edited posts

When a post is edited, thread subscribers receive a separate "Post edited"
email (`email/ForumMember_TopicEditNotification.ss`) rather than the new reply
email, and moderators get an "Edited post" subject. To stop emailing
subscribers about edits:

```yaml
FullscreenInteractive\SilverStripe\Forum\Model\ForumThreadSubscription:
  notify_on_edit: false
```
