<?php

namespace Siren\WordPress\Integration\Privacy;

use Siren\Customers\Core\Interfaces\CustomerDataRequests;

/**
 * The text Siren suggests for a store's privacy policy, through WordPress's
 * privacy policy guide.
 *
 * It speaks as the store ("we") to the shopper ("you"), and calls
 * collaborators "partners", because shoppers don't know Siren's word for
 * them. Paragraphs marked `privacy-policy-tutorial` are guidance for the
 * merchant, which WordPress leaves out of the policy.
 *
 * Every sentence describes what Siren does now. A change to what Siren keeps
 * about shoppers changes this text in the same pull request.
 */
final class CustomerPrivacyPolicyText
{
    /** The name the guide lists the text under. */
    public const POLICY_NAME = 'Siren';

    /**
     * @param string $storage Where the records live: {@see CustomerDataRequests::STORED_LOCALLY} or {@see CustomerDataRequests::STORED_IN_CLOUD}.
     */
    public static function html(string $storage): string
    {
        $cloud = $storage === CustomerDataRequests::STORED_IN_CLOUD;

        $paragraphs = [
            '<h2>' . esc_html__('Referral and affiliate program', 'siren-affiliates') . '</h2>',
            self::tutorial(esc_html__('This site uses Siren to run a referral or affiliate program. Siren suggests the text below as a starting point. Check it against how you run your program, keep only the paragraphs that match your setup, and have it reviewed by your own adviser. You decide the legal basis for this processing and should name it in your policy.', 'siren-affiliates')),
            '<p><strong class="privacy-policy-tutorial">' . esc_html__('Suggested text:', 'siren-affiliates') . ' </strong>' . esc_html__('We run a referral and affiliate program with Siren. It lets us credit our partners when someone they referred buys from us.', 'siren-affiliates') . '</p>',

            '<h3>' . esc_html__('What we keep', 'siren-affiliates') . '</h3>',
            self::p(esc_html__('Siren keeps a customer record for you only when you take part in our program. That happens when Siren records a purchase or renewal of yours, when you sign in or register after following a partner\'s link, or when we link you to a partner.', 'siren-affiliates')),
            self::p(esc_html__('The record holds your customer ID in our store, a one-way hash of your email address, and the name you gave our store. Siren\'s records never hold the email address itself. The record also links you to your visits, your purchases, the coupon codes you used, and any partner we have linked you to. It holds no address or phone number.', 'siren-affiliates')),

            '<h3>' . esc_html__('Why we keep it', 'siren-affiliates') . '</h3>',
            self::p(esc_html__('We use this record to credit the right partner for your purchases and renewals, to recognize you when you come back, and, where our program does this, to keep crediting the partner who referred you on your later purchases. We don\'t use it for advertising.', 'siren-affiliates')),
            self::p(esc_html__('Our partners can\'t see your name, your email address, or your customer record.', 'siren-affiliates')),

            '<h3>' . esc_html__('Where it\'s stored', 'siren-affiliates') . '</h3>',
            $cloud
                ? self::p(esc_html__('This website is connected to Siren Cloud, a service run by Novatorius, LLC, which stores this information for us and processes it only on our instructions. Our website hashes your email address before it sends anything to Siren Cloud.', 'siren-affiliates'))
                : self::p(esc_html__('Siren stores this information in this website\'s own database.', 'siren-affiliates')),

            '<h3>' . esc_html__('How long we keep it', 'siren-affiliates') . '</h3>',
            self::tutorial(esc_html__('Add your own retention period here once you have set it.', 'siren-affiliates')),
            self::p(esc_html__('We keep your customer record while our program needs it to credit purchases and linked partners, and remove it when it is no longer needed. Our records of past sales and commissions stay for our accounting, without the details that link them to you.', 'siren-affiliates')),

            '<h3>' . esc_html__('Your rights', 'siren-affiliates') . '</h3>',
            self::p(esc_html__('You can ask us for a copy of the data Siren holds about you, or ask us to erase it, using the contact details in this policy.', 'siren-affiliates')),
            self::p(esc_html__('A copy shows your customer records in our program, the name each of our stores knows you by, when they were first and last used, the visits, purchases and coupon codes linked to you, and whether you are linked to one of our partners. Your email address appears as a hash that can\'t be reversed.', 'siren-affiliates')),
            self::p(esc_html__('Erasing your data removes your customer ID, the hash of your email address, your name, and the links between you and your visits, purchases and partners. If your browser still holds our referral cookie, it is no longer linked to you. Our records of past sales and commissions stay for our accounting, without those links. A partner who was linked to you stops earning from your future purchases.', 'siren-affiliates')),
            $cloud
                ? self::tutorial(esc_html__('Siren adds itself to WordPress\'s Export Personal Data and Erase Personal Data tools, under Tools. This site is connected to Siren Cloud, so those tools export and erase the customer\'s records in Siren Cloud. Siren finds a customer by their account on this site.', 'siren-affiliates'))
                : self::tutorial(esc_html__('Siren adds itself to WordPress\'s Export Personal Data and Erase Personal Data tools, under Tools. Siren finds a customer by their account on this site, or by the hash of their email address.', 'siren-affiliates')),
            self::tutorial(esc_html__('If you use Siren\'s browser referral tracking, describe the referral cookie in your cookie notice as well, and connect it to your consent tool.', 'siren-affiliates')),
        ];

        return implode("\n\n", $paragraphs);
    }

    /**
     * @param string $escaped Text already escaped for HTML.
     */
    private static function p(string $escaped): string
    {
        return '<p>' . $escaped . '</p>';
    }

    /**
     * @param string $escaped Text already escaped for HTML.
     */
    private static function tutorial(string $escaped): string
    {
        return '<p class="privacy-policy-tutorial">' . $escaped . '</p>';
    }
}
