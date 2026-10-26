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
    'help' => 'picker.player.hint',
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
label) becomes a `fieldset` with a `legend`. After a refused save the first field with
an error has the focus (`src/Form/Extension/FieldErrorAttributesExtension.php`).

- A page that writes a group by hand (the teams of a match in
  `templates/pages/match/create.html.twig`) uses a `fieldset`, `form_label(…, null,
  {element: 'legend'})`, and the group's `form_errors()` at its end.
- An error must reach a field the page shows. A compound field passes its errors up to
  the whole form by default (`error_bubbling`), and pages do not show those: set
  `'error_bubbling' => false` where the error belongs to the group (as on
  `MatchEditType`'s `results`).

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

## See also

- [docs/patterns/add-controller-action.md](add-controller-action.md)
- [docs/patterns/add-entity.md](add-entity.md)
- [docs/architecture/request-lifecycle.md](../architecture/request-lifecycle.md)
