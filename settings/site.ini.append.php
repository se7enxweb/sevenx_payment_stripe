<?php /* #?ini charset="utf-8"?

# Stripe's webhook of Stripe Checkout needs no sign-in: the signature checked by charge/webhook is the permission.
[RoleSettings]
PolicyOmitList[]=charge/webhook

*/ ?>
