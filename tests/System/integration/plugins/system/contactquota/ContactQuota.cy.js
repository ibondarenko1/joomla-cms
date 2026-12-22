describe('Test the system contact quota plugin', () => {
  const submit = (contact, message) => {
    cy.visit(`/index.php?option=com_contact&view=contact&id=${contact.id}`);
    cy.get('#jform_contact_name').clear().type('Test visitor');
    cy.get('#jform_contact_email').clear().type('visitor@example.org');
    cy.get('#jform_contact_emailmsg').clear().type('Contact quota');
    cy.get('#jform_contact_message').clear().type(message);
    cy.get('#contact-form button[type="submit"]').click();
  };

  let ready = false;

  beforeEach(() => {
    ready = false;
    cy.task('queryDB', "SELECT enabled, params FROM #__extensions WHERE name = 'plg_system_contactquota'").then(([plugin]) => {
      expect(Number(plugin.enabled)).to.equal(0);
      expect(JSON.parse(plugin.params)).to.deep.equal({});
    });
    cy.task('queryDB', 'SELECT bucket_id FROM #__rate_limit').should('be.empty').then(() => {
      ready = true;
    });
    cy.task('clearEmails');
    cy.db_updateExtensionParameter('limit', '1', 'plg_system_contactquota');
    cy.db_enableExtension(1, 'plg_system_contactquota');
  });

  afterEach(() => {
    if (!ready) {
      return;
    }

    cy.db_enableExtension(0, 'plg_system_contactquota');
    cy.task('queryDB', "UPDATE #__extensions SET params = '{}' WHERE name = 'plg_system_contactquota'");
    cy.task('queryDB', 'SELECT bucket_id FROM #__rate_limit').then((rows) => {
      expect(rows).to.have.length.at.most(2);
      rows.forEach(({ bucket_id: id }) => {
        expect(id).to.match(/^[0-9a-f]{64}$/);
        cy.task('queryDB', `DELETE FROM #__rate_limit WHERE bucket_id = '${id}'`);
      });
    });
  });

  it('limits repeat submissions without blocking a different contact', () => {
    cy.db_createContact({ name: 'First contact', alias: 'first-contact', email_to: 'first@example.org' }).then((contact) => {
      submit(contact, 'First message');
      cy.checkForSystemMessage('Thank you for your email.');
      submit(contact, 'Repeat message');
      cy.checkForSystemMessage('Please wait before sending another message.');
    });
    cy.db_createContact({ name: 'Other contact', alias: 'other-contact', email_to: 'other@example.org' }).then((contact) => {
      submit(contact, 'Other message');
      cy.checkForSystemMessage('Thank you for your email.');
    });
    cy.task('getMails').then((mails) => {
      expect(mails).to.have.length(2);
      expect(mails[0].receivers).to.have.property('first@example.org');
      expect(mails[0].body).to.include('First message');
      expect(mails[1].receivers).to.have.property('other@example.org');
      expect(mails[1].body).to.include('Other message');
    });
  });
});
