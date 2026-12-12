# How to Add a Form Type

## When to use

Add a form type when you need to collect or validate user input for an entity.
Each form operation (create, edit, delete) gets its own type class.
Form types live in `src/Form/Type/` and follow the `XxxActionType` naming convention.

## Files to create/modify

- `src/Form/Type/XxxEditType.php` -- the form type class
- `src/Controller/XxxController.php` -- controller action that handles the form
- `templates/pages/xxx/edit.html.twig` -- template that renders the form

## Step-by-step

### 1. Create the form type class

All form types are `final class` extending `AbstractType`.
Set `data_class` in `configureOptions` to bind the form to an entity.
Use translation keys for labels, help text, placeholders, and validation-facing messages.

```php
<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Entity\XxxEntity;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class XxxEditType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => XxxEntity::class,
        ]);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'attr' => ['maxlength' => 100],
            ])
            ->add('description', TextareaType::class, [
                'attr' => ['maxlength' => 5000],
                'help' => 'xxx.description.help',
            ]);
    }
}
```

### 2. Add a file upload field (if needed)

File uploads use `mapped => false` because the file is handled separately from the entity.
Use the `File` constraint to limit size and allowed MIME types.

```php
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Validator\Constraints\File;

$builder->add('avatar', FileType::class, [
    'label' => 'xxx.avatar.label',
    'mapped' => false,
    'required' => false,
    'constraints' => [
        new File([
            'maxSize' => '2M',
            'mimeTypes' => [
                'image/jpeg',
                'image/png',
                'image/webp',
            ],
            'mimeTypesMessage' => 'xxx.avatar.invalid_type',
        ]),
    ],
]);
```

### 3. Add an entity selection field (if needed)

Use `EntityType` with a `query_builder` to filter the available options.

```php
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Doctrine\ORM\EntityRepository;

$builder->add('owner', EntityType::class, [
    'class' => UserEntity::class,
    'choice_label' => 'username',
    'placeholder' => 'xxx.owner.placeholder',
    'query_builder' => function (EntityRepository $er) {
        return $er->createQueryBuilder('u')
            ->where('u.team IS NULL')
            ->orderBy('u.username', 'ASC');
    },
]);
```

To choose players or teams, do not build an `EntityType` with a full list: use the
picker (see [design/daylight.md](../design/daylight.md#pickers)).
`PlayerAutocompleteType` chooses players; `RecipientAutocompleteType` chooses players
and teams in one field (its data is a list of `UserEntity` and `TeamEntity`). Both only
accept active players and teams and load suggestions while the user types.

```php
$builder->add('participants', PlayerAutocompleteType::class, [
    'label' => 'match.label.players',
    'team' => $result->team,                  // its members come first
    'stored' => $result->getParticipants(),   // stay, even if they left the league since
]);
```

### 4. Handle the form in the controller

```php
$form = $this->createForm(XxxEditType::class, $xxxEntity);
$form->handleRequest($request);

if ($form->isSubmitted() && $form->isValid()) {
    // Handle unmapped fields (e.g. file uploads)
    $avatarFile = $form->get('avatar')->getData();
    if ($avatarFile) {
        $avatarManager->uploadAvatar($avatarFile, $xxxEntity);
    }

    $this->xxxService->updateXxx($user, $form->getData());

    return $this->redirectToRoute('app_xxx_show', ['id' => $xxxEntity->id]);
}

return $this->render('pages/xxx/edit.html.twig', ['form' => $form]);
```

### 5. Let the theme show errors and hints

Render fields with `form_row()` (or `form_widget(form)` for the whole form). The shared
theme `templates/form/form_theme.html.twig` follows the Daylight rule "Errors at the
field" ([design/daylight.md](../design/daylight.md)): the error right below its field,
then the help text, and the field points to both (`aria-invalid`, `aria-describedby`).
A field made of several controls (expanded choices, a duration, a collection with a
label) becomes a `fieldset` with a `legend`. After a refused save the summary on top
has the focus (`src/Form/Extension/FieldErrorAttributesExtension.php`).

- A page that writes a group by hand (the teams of a match in
  `templates/pages/match/create.html.twig`) uses a `fieldset`, `form_label(…, null,
  {element: 'legend'})`, and the group's `form_errors()` at its end.
- An error must reach a field the page shows. A compound field passes its errors up to
  the whole form by default (`error_bubbling`), where they land in the summary on top
  instead of at the field: set `'error_bubbling' => false` where the error belongs to
  the group (as on `MatchEditType`'s `results`).
- The summary on top (Daylight "Errors at the field", "Refused as a whole"): the theme
  draws the root form's `form_errors()` as a red notice with its title ("1 problem
  needs your attention"), each error of the whole form once, then each field error as
  a link to its field, the label and then the field's own message ("Name: “Leffler-Stark”
  is already a team. Choose another name."). A field in a row of a list carries the
  row's number by position ("Team 2: …"). `form_widget(form)` and `form(form)` print it
  themselves; a page that writes its rows one by one prints `{{ form_errors(form) }}`
  right after `form_start()` (match create and edit, message, team edit). The summary
  always has the focus.
- A refused one-time key and a refused CSRF check say the same text,
  `FieldErrorAttributesExtension::REFUSED` ("Nothing was saved: this form had
  expired. …"). The key uses the constant; the CSRF check's own sentence is translated
  into it in `translations/validators+intl-icu.en.json`. When a field has an error as
  well, these two leave the summary (the form sent back works on the next send); any
  other error of the whole form stays.

### 6. Forms that create something

The same create form can arrive twice: a double click before the scripts have loaded,
a click while Turbo shows the next page, or sending again after an answer got lost.
Without a guard each one stores a new row (a second match, rated again; a message
every recipient gets twice). Forms that create a match, a message or reply, or a news
entry carry a one-time key for that:

- `src/Form/Type/SubmissionKeyType.php`, a hidden field: every form the server hands out
  gets a new key (32 hex characters). A malformed key, or none, refuses the form (422)
  and comes back as a new one; the summary on top says why (step 5).
- The edit type adds it with `SubmissionKeyType::addTo($builder)`, only when asked
  (option `with_submission_key`), so edit forms never show or change the key.
- What the entity stores is a hash of the key and what was sent (without the CSRF
  token, line breaks counted alike). The same form with the same content is a repeat.
  A page restored with Back still holds its key; changed and sent again, it is a new
  entry. Common practice compares the content too, but refuses a changed request
  ([IETF draft](https://datatracker.ietf.org/doc/draft-ietf-httpapi-idempotency-key-header/),
  section 2.7, answers 422; also <https://docs.stripe.com/api/idempotent_requests>). A
  page restored with Back cannot ask for a new key, so here it is a new entry instead.
- Not for forms with a file field: an uploaded file cannot be part of the hash.
- The entity keeps the key in a nullable `submission_key` column, unique together with
  the author column (for example `created_by`). Rows from before stay null.
- The controller or service looks for the author's row with that key first and, for a
  repeat, leads to where the first request went. Two requests at the same moment both
  find nothing: it catches `UniqueConstraintViolationException`, looks again, and
  rethrows when nothing is found (any other duplicate is a real error).
- The form page calls `setPrivate()` on its response: a cached copy would hand out the
  same key twice, and a second new entry would pass for a repeat.

Examples: `MatchService::enter()`, `MessageService::createMessage()`, and
`NewsController::add()`. The page tests in `tests/Application/MatchFormPageTest.php`
cover the cases, including two requests at the same moment
(`tests/Application/OtherRequestStoresFirst.php`).

## Verify

```bash
make run-tests
```

## Checklist

- [ ] Form type is `final class` in `src/Form/Type/`
- [ ] `data_class` is set in `configureOptions`
- [ ] Labels, help text, placeholders, and validation messages use translation keys
- [ ] File upload fields use `mapped => false` with a `File` constraint
- [ ] Controller follows `handleRequest` / `isSubmitted` / `isValid` pattern
- [ ] Each operation (create, edit, delete) has its own form type
- [ ] Form redirects on success (POST-redirect-GET)
- [ ] A form that creates something carries the one-time key (step 6), if a second row would hurt

## See also

- [docs/patterns/add-controller-action.md](add-controller-action.md)
- [docs/patterns/add-entity.md](add-entity.md)
- [docs/architecture/request-lifecycle.md](../architecture/request-lifecycle.md)
